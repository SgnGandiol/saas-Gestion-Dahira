<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\MemberProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function memberPhoto(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:jpeg,jpg,png,webp|max:4096',
        ]);

        $ext      = $request->file('file')->getClientOriginalExtension() ?: 'jpg';
        $filename = Str::uuid() . '.' . $ext;
        $request->file('file')->storeAs('uploads/members', $filename, 'public');

        return response()->json(['url' => asset('storage/uploads/members/' . $filename)]);
    }

    /** Espace membre : le membre connecté remplace sa photo de profil. */
    public function myPhoto(Request $request, MemberProfileService $profiles): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:jpeg,jpg,png,webp|max:4096',
        ]);

        /** @var Member $member garanti par auth:member */
        $member = Auth::guard('member')->user();
        $member = $profiles->updatePhoto($member, $request->file('file'));

        return response()->json(['url' => $member->photo_url]);
    }
}
