<?php

namespace Database\Seeders;

use App\Models\Dahira;
use App\Models\Member;
use App\Models\MemberCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Membres réels du Dahira Mafatihul Jinan + catégories X / L / XL.
 *
 * Idempotent : relançable sans créer de doublons
 * (clé : dahira + prénom + nom + catégorie + notes,
 * ce qui distingue les homonymes de même catégorie).
 *
 * Usage : php artisan db:seed --class=MafatihulJinaneSeeder --force
 * Cibler un autre dahira : MJ_DAHIRA_SLUG=mon-slug php artisan db:seed ...
 */
class MafatihulJinaneSeeder extends Seeder
{
    /** code => [label, montant hebdomadaire, couleur, ordre] */
    private const CATEGORIES = [
        'X'  => ['Petit',  100, '#3b82f6', 1],
        'L'  => ['Moyen',  200, '#f59e0b', 2],
        'XL' => ['Adulte', 400, '#10b981', 3],
    ];

    /** [prénom, nom, catégorie, notes] */
    private const FEMMES = [
        ['Mère Mareme',    'Barr',   'XL'],
        ['Awa',            'Guene',  'XL'],
        ['Fatou',          'Loum',   'L'],
        ['Diarry',         'Dieng',  'L'],
        ['Khoudia',        'Loum',   'L'],
        ['Binta',          'Ndiaye', 'L'],
        ['Awa',            'Ndiaye', 'X'],
        ['Mame Diarra',    'Ndiaye', 'L'],
        ['Awa',            'Loum',   'L'],
        ['Ndeye',          'Sarr',   'XL'],
        ['Maty',           'Ndiaye', 'XL'],
        ['Anta',           'Beye',   'XL'],
        ['Mareme',         'Cissé',  'L'],
        ['Thiané',         'Cissé',  'L'],
        ['Tabara',         'Sarr',   'L'],
        ['Seynabou',       'Mbaye',  'L'],
        ['Astou',          'Gawane', 'X'],
        ['Kiné',           'Sarr',   'L'],
        ['Khady',          'Ndiaye', 'XL'],
        ['Ma Anta',        'Niang',  'XL'],
        ['Amy',            'Cissé',  'L'],
        ['Nabou',          'Ndiaye', 'XL'],
        ['Néné',           'Loum',   'XL'],
        ['Mame Diarra',    'Fall',   'XL'],
        ['Maty',           'Loum',   'L'],
        ['Penda',          'Gueye',  'XL'],
        ['Fama',           'Mbow',   'X'],
        ['Oumy',           'Ndiaye', 'XL'],
        ['Ndeye Touty',    'Fall',   'X'],
        ['Ndeye Seynabou', 'Loum',   'XL'],
    ];

    private const HOMMES = [
        ['Baye Baba',      'Niang',    'X'],
        ['Ibra',           'Nang',     'X'],
        ['Pape Maguette',  'Niang',    'X'],
        ['Fallou',         'Loum',     'L'],
        ['Ma Cheikh',      'Diop',     'XL'],
        ['Aladji',         'Camar',    'L'],
        ['Baye Yoro',      'Fall',     'X'],
        ['Saliou',         'Guisse',   'L'],
        ['Pape',           'Lo',       'X'],
        ['Amsa',           '',         'X',  'Nom de famille non renseigné'],
        ['Samba',          'Cissé',    'L'],
        ['Ameth',          'Loum',     'L'],
        ['Papa',           'Dieng',    'X'],
        ['Baye',           'Dieng',    'X'],
        ['Aziz',           'Dieng',    'L'],
        ['Boubacar',       'Ndiaye',   'L'],
        ['Pape',           'Faye',     'L'],
        ['Khadim',         'Thiam',    'L'],
        ['Baye Cheikh',    'Loum',     'X'],
        ['Talla',          'Mbow',     'XL'],
        ['Cheikh',         'Ndiaye',   'XL'],
        ['Ndongo',         'Niang',    'XL'],
        ['Baye Zalle',     'Loum',     'X'],
        ['Fallou',         'Loum',     'XL'],
        ['Cheikh',         'Faye',     'XL'],
        ['Ameth',          'Fall',     'L'],
        ['Baye',           'Mbaye',    'L'],
        ['Baye Lakhate',   'Kassé',    'X'],
        ['Adama',          'Guéne',    'XL'],
        ['Baye Brille',    'Seck',     'XL'],
        ['Babacar',        'Loum',     'X'],
        ['S. Khadim',      'Fall',     'XL'],
        ['Abdou Rakhmane', 'Faye',     'XL'],
        ['Mbaye',          'Lo',       'XL'],
        ['Fodé',           'Touré',    'X'],
        ['Papa',           'Deurgeûn', 'X'],
        ['Medoûne',        'Mbaye',    'XL'],
        ['Abdoul Ahah',    'Niang',    'XL'],
        ['Ameth',          'Niang',    'X',  'Saisi « Améthyste Niang » (correction auto probable)'],
        ['Dame',           'Niang',    'XL'],
        ['Adama',          'Cissé',    'L'],
        ['Baye Mor',       'Faye',     'X'],
        ['Baye Salla',     'Mbow',     'L'],
        ['Abdou',          'Diop',     'XL'],
        ['Ameth',          'Niang',    'X',  'Surnom : Cheikh (saisi « Améth Niang Cheikh »)'],
        ['Ameth',          'Cissé',    'X'],
        ['Assane',         'Lo',       'XL'],
        ['Lamine',         'Seck',     'X',  'Surnom : Daradja'],
        ['Mame Cheikh',    'Niang',    'XL'],
        ['Modou',          'Faye',     'XL'],
        ['Fallou',         'Sarr',     'X'],
        ['Baye Zale',      'Sylla',    'XL'],
    ];

    public function run(): void
    {
        $dahira = $this->findDahira();
        if (! $dahira) {
            $this->command->error('Dahira « Mafatihul Jinan » introuvable. Rien n\'a été créé.');
            $this->command->line('Créez-le via l\'inscription, ou précisez MJ_DAHIRA_SLUG.');
            return;
        }

        $this->command->info("Dahira cible : {$dahira->name} (id {$dahira->id}, slug {$dahira->slug})");

        DB::transaction(function () use ($dahira) {
            $categories = $this->seedCategories($dahira);

            $created = 0;
            $existing = 0;
            foreach ([['female', self::FEMMES], ['male', self::HOMMES]] as [$gender, $rows]) {
                foreach ($rows as $row) {
                    [$first, $last, $code] = $row;
                    $notes = $row[3] ?? null;

                    $member = Member::withoutGlobalScopes()->firstOrCreate(
                        [
                            'dahira_id'          => $dahira->id,
                            'first_name'         => $first,
                            'last_name'          => $last,
                            'member_category_id' => $categories[$code]->id,
                            'notes'              => $notes,
                        ],
                        [
                            'gender'    => $gender,
                            'is_active' => true,
                        ]
                    );

                    $member->wasRecentlyCreated ? $created++ : $existing++;
                }
            }

            $this->command->info("Membres : {$created} créés, {$existing} déjà présents.");
        });
    }

    private function findDahira(): ?Dahira
    {
        if ($slug = env('MJ_DAHIRA_SLUG')) {
            return Dahira::where('slug', $slug)->first();
        }

        return Dahira::where('name', 'ilike', 'mafatihul%jinan%')
            ->orWhere('slug', 'like', 'mafatihul-jinan%')
            ->orderBy('id')
            ->first();
    }

    /** @return array<string, MemberCategory> */
    private function seedCategories(Dahira $dahira): array
    {
        $result = [];
        foreach (self::CATEGORIES as $code => [$label, $amount, $color, $order]) {
            $result[$code] = MemberCategory::withoutGlobalScopes()->updateOrCreate(
                ['dahira_id' => $dahira->id, 'name' => $code],
                [
                    'label'         => $label,
                    'weekly_amount' => $amount,
                    'color'         => $color,
                    'sort_order'    => $order,
                    'is_default'    => $code === 'XL',
                ]
            );
        }

        // Une seule catégorie par défaut : XL
        MemberCategory::withoutGlobalScopes()->where('dahira_id', $dahira->id)
            ->where('name', '!=', 'XL')
            ->update(['is_default' => false]);

        $this->command->info('Catégories X (100 F), L (200 F), XL (400 F) prêtes.');

        return $result;
    }
}
