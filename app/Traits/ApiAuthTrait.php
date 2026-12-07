<?php

namespace App\Traits;

use App\Models\Satpam;
use App\Models\User;

trait ApiAuthTrait
{
    /**
     * Mengambil user yang sedang login melalui Sanctum.
     */
    protected function apiUser()
    {
        return auth('sanctum')->user();
    }

    /**
     * Mengambil Satpam yang login.
     */
    protected function apiSatpam(): ?Satpam
    {
        $user = $this->apiUser();

        return $user instanceof Satpam ? $user : null;
    }

    /**
     * Mengambil User BOS yang login.
     */
    protected function apiBos(): ?User
    {
        $user = $this->apiUser();

        return $user instanceof User ? $user : null;
    }

    /**
     * Mengambil ID Satpam login.
     */
    protected function apiSatpamId(): ?int
    {
        return $this->apiSatpam()?->id;
    }

    /**
     * Mengambil ID User BOS login.
     */
    protected function apiBosId(): ?int
    {
        return $this->apiBos()?->id;
    }

    /**
     * Mengambil comid dari akun login.
     */
    protected function apiComid(): ?int
    {
        $user = $this->apiUser();

        if (!$user || !in_array(get_class($user), [
            Satpam::class,
            User::class,
        ], true)) {
            return null;
        }

        return $user->comid ? (int) $user->comid : null;
    }

    /**
     * Response jika akses tidak diizinkan.
     */
    protected function apiUnauthorized()
    {
        return response()->json([
            'success' => false,
            'message' => 'Akses tidak diizinkan atau token tidak valid.',
        ], 403);
    }
}