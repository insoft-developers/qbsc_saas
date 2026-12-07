<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PaketLangganan;
use App\Models\QbscSetting;
use App\Models\RunningText;
use App\Models\Satpam;
use App\Traits\ApiAuthTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    use ApiAuthTrait;

    /**
     * LOGIN SATPAM
     * Endpoint ini tetap public, tidak membutuhkan token.
     */
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $satpam = Satpam::with('company')
            ->where('whatsapp', $request->username)
            ->first();

        // Periksa akun ditemukan terlebih dahulu
        if (!$satpam || !Hash::check($request->password, $satpam->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Username atau password salah.',
            ], 401);
        }

        // Periksa status akun
        if ((int) $satpam->is_active !== 1) {
            return response()->json([
                'success' => false,
                'message' => 'Akun anda tidak aktif.',
            ], 401);
        }

        // Hapus token lama
        $satpam->tokens()->delete();

        // Buat token baru
        $token = $satpam->createToken('satpam-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'token' => $token,
            'data' => $satpam,
        ]);
    }

    /**
     * CEK PAKET PERUSAHAAN
     */
    public function checkPaket(Request $request)
    {
        $satpam = $this->apiSatpam();

        if ($satpam) {
            // Jika login sebagai Satpam, ambil comid dari token
            $comid = $satpam->comid;
        } else {
            // Jika login sebagai BOS (User), ambil comid dari Flutter
            $user = $request->user();

            if (!$user) {
                return $this->apiUnauthorized();
            }

            $request->validate([
                'comid' => 'required|integer',
            ]);

            $comid = $request->comid;

            // Pastikan perusahaan tersebut milik User BOS
            if ((int) $user->comid !== (int) $comid) {
                return $this->apiUnauthorized();
            }
        }

        if (!$comid) {
            return $this->apiUnauthorized();
        }

        $com = Company::find($comid);

        if (!$com) {
            return response()->json([
                'success' => false,
                'message' => 'Data perusahaan tidak ditemukan.',
            ], 404);
        }

        if (!$com->paket_id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum memiliki paket!',
            ]);
        }

        if ((int) $com->is_active !== 1) {
            return response()->json([
                'success' => false,
                'message' => 'Perusahaan anda tidak aktif!',
            ]);
        }

        if ($com->expired_date && Carbon::now()->gt($com->expired_date)) {
            return response()->json([
                'success' => false,
                'message' => 'Paket anda sudah expired!',
            ]);
        }

        $paket = PaketLangganan::find($com->paket_id);

        if (!$paket) {
            return response()->json([
                'success' => false,
                'message' => 'Data paket tidak ditemukan.',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Paket aktif!',
            'is_mobile_app' => $paket->is_mobile_app,
            'is_user_area' => $paket->is_user_area,
            'expired_date' => $com->expired_date,
            'data' => $paket,
        ]);
    }

    /**
     * PROFILE SATPAM LOGIN
     */
    public function profile(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam) {
            return $this->apiUnauthorized();
        }

        return response()->json([
            'success' => true,
            'data' => $satpam->load('company'),
        ]);
    }

    /**
     * UPDATE PROFILE SATPAM LOGIN
     */
    public function updateSatpamProfile(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'whatsapp' => [
                'required',
                'string',
                'max:20',
                Rule::unique('satpams', 'whatsapp')->ignore($satpam->id),
            ],
        ]);

        $satpam->name = $validated['name'];
        $satpam->whatsapp = $validated['whatsapp'];
        $satpam->save();

        return response()->json([
            'success' => true,
            'message' => 'Data Satpam berhasil diperbarui.',
        ]);
    }

    /**
     * UBAH PASSWORD SATPAM LOGIN
     */
    public function ubah_password(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'old_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if (!Hash::check($validated['old_password'], $satpam->password)) {
            throw ValidationException::withMessages([
                'old_password' => ['Password lama tidak sesuai'],
            ]);
        }

        $satpam->password = Hash::make($validated['new_password']);
        $satpam->save();

        // Cabut token lama agar login ulang diperlukan
        $satpam->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah. Silakan login kembali.',
        ]);
    }

    /**
     * RUNNING TEXT PERUSAHAAN SATPAM LOGIN
     */
    public function runningText(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $rt = RunningText::where('comid', $satpam->comid)->first();
        $setting = QbscSetting::find(1);

        return response()->json([
            'success' => true,
            'data' => $rt ? $rt->text : [],
            'whatsapp' => $setting->whatsapp ?? null,
        ]);
    }
}
