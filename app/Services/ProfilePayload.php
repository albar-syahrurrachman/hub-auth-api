<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class ProfilePayload
{
    /** @return array<string, mixed> */
    public static function from(User $user): array
    {
        $avatar = $user->avatar;

        if ($avatar !== null && $avatar !== '') {
            if (! preg_match('~^https?://~i', $avatar)) {
                /** @var FilesystemAdapter $publicDisk */
                $publicDisk = Storage::disk('public');
                $avatar = $publicDisk->url($avatar);
            }
        } else {
            $avatar = null;
        }

        $dateOfBirth = $user->tanggal_lahir === null
            ? null
            : Carbon::parse($user->tanggal_lahir)->format('Y-m-d');

        return [
            'user_uuid' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar' => $avatar,
            'tanggal_lahir' => $dateOfBirth,
            'jenis_kelamin' => $user->jenis_kelamin,
            'status_pernikahan' => $user->status_pernikahan,
            'date_of_birth' => $dateOfBirth,
            'gender' => $user->jenis_kelamin,
            'marital_status' => $user->status_pernikahan,
        ];
    }
}
