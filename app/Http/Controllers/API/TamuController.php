<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Tamu;
use App\Traits\ApiAuthTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class TamuController extends Controller
{
    use ApiAuthTrait;

    /**
     * Cek QR Tamu
     */
    public function checkQrTamu(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'qrcode' => 'required|string',
        ]);

        $data = Tamu::where('uuid', $validated['qrcode'])
            ->where('comid', $satpam->comid)
            ->where('is_status', '<', 3)
            ->first();

        if ($data) {
            return response()->json([
                'success' => true,
                'message' => 'Berhasil',
                'data' => $data,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Data tidak ditemukan',
            'data' => [],
        ]);
    }

    /**
     * Simpan data tamu masuk / keluar
     */
    public function saveDataTamu(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'id' => 'required|integer',
            'masuk' => 'required|in:masuk,pulang',
        ]);

        $tamu = Tamu::where('id', $validated['id'])
            ->where('comid', $satpam->comid)
            ->first();

        if (!$tamu) {
            return response()->json([
                'success' => false,
                'message' => 'Data tamu tidak ditemukan.',
            ], 404);
        }

        $timezone = $tamu->company?->timezone ?? 'Asia/Jakarta';
        $now = Carbon::now($timezone);

        if ($validated['masuk'] == 'masuk') {
            $tamu->satpam_id = $satpam->id;
            $tamu->is_status = 2;
            $tamu->arrive_at = $now->format('Y-m-d H:i:s');
        } else {
            $tamu->satpam_id_pulang = $satpam->id;
            $tamu->is_status = 3;
            $tamu->leave_at = $now->format('Y-m-d H:i:s');
        }

        $tamu->save();

        return response()->json([
            'success' => true,
            'message' => 'Berhasil',
        ]);
    }

    /**
     * Tambah data tamu
     */
    public function tambahDataTamu(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'nama_tamu' => 'required|string|max:100',
            'jumlah_tamu' => 'required',
            'tujuan' => 'required',
            'whatsapp' => 'nullable',
            'foto' => 'nullable|image|mimes:jpg,jpeg,png',
        ]);

        $path = null;

        if ($request->hasFile('foto')) {
            $file = $request->file('foto');

            $manager = new ImageManager(new Driver());
            $image = $manager->read($file->getRealPath());

            if ($image->width() > 1280) {
                $image->scale(width: 1280);
            }

            $folder = storage_path('app/public/tamu');

            if (!file_exists($folder)) {
                mkdir($folder, 0755, true);
            }

            $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $savePath = $folder . '/' . $filename;

            $image->save($savePath, 80);

            $path = 'tamu/' . $filename;
        }

        $timezone = Company::where('id', $satpam->comid)
            ->value('timezone') ?? 'Asia/Jakarta';

        $now = Carbon::now($timezone);

        Tamu::create([
            'nama_tamu' => $validated['nama_tamu'],
            'jumlah_tamu' => $validated['jumlah_tamu'],
            'tujuan' => $validated['tujuan'],
            'whatsapp' => $validated['whatsapp'] ?? null,
            'foto' => $path,
            'uuid' => Str::uuid(),
            'is_status' => 2,
            'created_by' => -1,
            'comid' => $satpam->comid,
            'satpam_id' => $satpam->id,
            'arrive_at' => $now->format('Y-m-d H:i:s'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data berhasil disimpan.',
        ]);
    }

    /**
     * Daftar tamu
     */
    public function getListTamu(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $data = Tamu::where('comid', $satpam->comid)
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Tandai tamu pulang
     */
    public function updateStatusTamu(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'id' => 'required|integer',
        ]);

        $data = Tamu::where('id', $validated['id'])
            ->where('comid', $satpam->comid)
            ->first();

        if (!$data) {
            return response()->json([
                'success' => false,
                'message' => 'Data tamu tidak ditemukan.',
            ], 404);
        }

        $timezone = $data->company?->timezone ?? 'Asia/Jakarta';
        $now = Carbon::now($timezone);

        $data->satpam_id_pulang = $satpam->id;
        $data->leave_at = $now->format('Y-m-d H:i:s');
        $data->is_status = 3;

        $data->save();

        return response()->json([
            'success' => true,
            'message' => 'Tamu berhasil ditandai pulang.',
        ]);
    }
}
