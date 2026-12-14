<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberProfileChange;
use App\Models\Scopes\TenantScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Profil complété par le membre (espace membre), appliqué directement et journalisé.
 * Le membre ne touche ni à sa maison, ni à sa catégorie, ni à son adhésion, ni à son statut.
 */
class MemberProfileService
{
    /** Champs modifiables par le membre. */
    public const EDITABLE = ['first_name', 'last_name', 'phone', 'email', 'gender', 'profession'];

    /** Champs utiles à la carte de membre (taux de remplissage), avec leur poids. */
    public const COMPLETION = ['photo_url' => 40, 'phone' => 20, 'profession' => 20, 'email' => 20];

    public const PHOTO_DIR = 'uploads/members';

    /** Applique les champs fournis (clé absente = inchangé) et journalise chaque changement. */
    public function update(Member $member, array $input): Member
    {
        $data = [];
        foreach (self::EDITABLE as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }
            $value = is_string($input[$field]) ? trim($input[$field]) : $input[$field];
            $data[$field] = $value === '' ? null : $value;
        }

        foreach (['first_name' => 'Le prénom', 'last_name' => 'Le nom'] as $field => $label) {
            if (array_key_exists($field, $data) && mb_strlen((string) $data[$field]) < 2) {
                throw ValidationException::withMessages([$field => "$label est obligatoire."]);
            }
        }
        if (array_key_exists('gender', $data) && ! in_array($data['gender'], ['male', 'female'], true)) {
            throw ValidationException::withMessages(['gender' => 'Genre invalide.']);
        }
        if (! empty($data['email']) && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Adresse email invalide.']);
        }
        if (! empty($data['phone'])) {
            $data['phone'] = $this->checkPhone($member, $data['phone']);
        }

        DB::transaction(function () use ($member, $data) {
            foreach ($data as $field => $value) {
                $this->log($member, $field, $member->{$field}, $value);
            }
            $member->forceFill($data)->save();
        });

        return $member->refresh();
    }

    /** Nouvelle photo (déjà recadrée côté client) ; l'ancienne est supprimée. */
    public function updatePhoto(Member $member, UploadedFile $file): Member
    {
        $old  = $member->photo_url;
        $path = $file->storeAs(self::PHOTO_DIR, Str::uuid().'.'.($file->extension() ?: 'jpg'), 'public');
        $url  = asset('storage/'.$path);

        DB::transaction(function () use ($member, $old, $url) {
            $this->log($member, 'photo_url', $old, $url);
            $member->forceFill(['photo_url' => $url, 'photo_updated_at' => now()])->save();
        });

        $this->deleteStoredPhoto($old);

        return $member->refresh();
    }

    /** @return array{percent: int, missing: string[]} */
    public static function completion(Member $member): array
    {
        $percent = 0;
        $missing = [];
        foreach (self::COMPLETION as $field => $weight) {
            if (filled($member->{$field})) {
                $percent += $weight;
            } else {
                $missing[] = $field;
            }
        }

        return ['percent' => $percent, 'missing' => $missing];
    }

    /** Sénégal (9 chiffres, 7x / 3x) ou international (+indicatif) ; unique dans le dahira. */
    private function checkPhone(Member $member, string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        $local = strlen($digits) === 9;
        if (! ($local && preg_match('/^[37]/', $digits)) && ! (strlen($digits) >= 11 && strlen($digits) <= 15)) {
            throw ValidationException::withMessages(['phone' => 'Numéro invalide (ex. 77 123 45 67 ou +221 77 123 45 67).']);
        }

        // Même numéro (comparé sur les 9 derniers chiffres) chez un autre membre du dahira
        $tail = substr($digits, -9);
        $taken = Member::withoutGlobalScope(TenantScope::class)
            ->where('dahira_id', $member->dahira_id)
            ->where('id', '!=', $member->id)
            ->whereNotNull('phone')
            ->pluck('phone')
            ->contains(fn ($p) => substr(preg_replace('/\D/', '', (string) $p) ?? '', -9) === $tail);
        if ($taken) {
            throw ValidationException::withMessages(['phone' => 'Ce numéro est déjà celui d\'un autre membre. Contactez le bureau.']);
        }

        return $local ? '+221'.$digits : '+'.$digits;
    }

    private function log(Member $member, string $field, $before, $after): void
    {
        if ((string) $before === (string) $after) {
            return;
        }
        MemberProfileChange::withoutGlobalScope(TenantScope::class)->create([
            'dahira_id'       => $member->dahira_id,
            'member_id'       => $member->id,
            'field'           => $field,
            'before'          => $before,
            'after'           => $after,
            'actor_member_id' => $member->id,
        ]);
    }

    /** Supprime une photo stockée par l'application (jamais une URL externe). */
    private function deleteStoredPhoto(?string $url): void
    {
        $marker = '/storage/'.self::PHOTO_DIR.'/';
        if ($url && ($pos = strpos($url, $marker)) !== false) {
            Storage::disk('public')->delete(self::PHOTO_DIR.'/'.basename(substr($url, $pos)));
        }
    }
}
