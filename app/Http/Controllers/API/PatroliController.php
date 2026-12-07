<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\DocBoxOption;
use App\Models\DocChick;
use App\Models\Ekspedisi;
use App\Models\JadwalPatroli;
use App\Models\JadwalPatroliDetail;
use App\Models\Kandang;
use App\Models\KandangAlarm;
use App\Models\KandangKipas;
use App\Models\KandangLampu;
use App\Models\KandangSuhu;
use App\Models\Lokasi;
use App\Models\Mesin;
use App\Models\Patroli;
use App\Models\PatroliKandang;
use App\Models\Satpam;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use App\Traits\ApiAuthTrait;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;

class PatroliController extends Controller
{
    use ApiAuthTrait;

    public function sendPatrolitoServer(Request $request)
    {
        // Identitas Satpam harus berasal dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'id' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'location_id' => 'required|integer',
            'location_code' => 'required',
            'latitude' => 'required',
            'longitude' => 'required',
            'note' => 'nullable|string',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
            'jam_awal_patroli' => 'nullable',
            'jam_akhir_patroli' => 'nullable',
        ]);

        $photoPath = null;

        try {
            // Cek UUID milik Satpam yang sedang login
            $existing = Patroli::where('uuid', $validated['id'])
                ->where('comid', $satpam->comid)
                ->where('satpam_id', $satpam->id)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            // Pastikan lokasi merupakan milik perusahaan Satpam
            $lokasi = Lokasi::where('id', $validated['location_id'])
                ->where('comid', $satpam->comid)
                ->first();

            if (!$lokasi) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lokasi tidak ditemukan atau bukan milik perusahaan Anda',
                ], 422);
            }

            // Simpan foto jika tersedia
            if ($request->hasFile('photo')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('photo'),
                    'patroli'
                );
            }

            try {
                $patroli = Patroli::create([
                    'uuid' => $validated['id'],
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],
                    'jam_awal' => $lokasi->jam_awal,
                    'jam_akhir' => $lokasi->jam_akhir,
                    'location_id' => $lokasi->id,
                    'location_code' => $validated['location_code'],

                    // Identitas dari token, bukan request Android
                    'satpam_id' => $satpam->id,
                    'comid' => $satpam->comid,

                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'note' => $validated['note'] ?? null,
                    'photo_path' => $photoPath,
                    'jam_awal_patroli' => $validated['jam_awal_patroli'] ?? null,
                    'jam_akhir_patroli' => $validated['jam_akhir_patroli'] ?? null,
                ]);
            } catch (QueryException $e) {

                // Antisipasi request sync bersamaan
                $existing = Patroli::where('uuid', $validated['id'])
                    ->where('comid', $satpam->comid)
                    ->where('satpam_id', $satpam->id)
                    ->first();

                if ($existing) {
                    if ($photoPath) {
                        Storage::disk('public')->delete($photoPath);
                    }

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah tersimpan',
                        'data' => $existing,
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data patroli tersimpan',
                'data' => $patroli,
            ]);
        } catch (\Throwable $th) {

            // Hapus foto jika proses database gagal
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            Log::error('Sync patroli gagal', [
                'uuid' => $request->id,
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }




    public function patroliKandangToServer(Request $request)
    {
        // Ambil identitas Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required|integer',
            'std_temp' => 'nullable',
            'temperature' => 'nullable',
            'fan_amount' => 'nullable',
            'kipas' => 'nullable',
            'is_alarm_on' => 'nullable',
            'is_lamp_on' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID milik Satpam yang sedang login
            $existing = PatroliKandang::where('uuid', $validated['uuid'])
                ->where('comid', $satpam->comid)
                ->where('satpam_id', $satpam->id)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            // Pastikan kandang milik perusahaan Satpam
            $kandang = Kandang::where('id', $validated['kandang_id'])
                ->where('comid', $satpam->comid)
                ->first();

            if (!$kandang) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kandang tidak ditemukan atau bukan milik perusahaan Anda',
                ], 422);
            }

            // Proses foto
            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = PatroliKandang::create([
                    'uuid' => $validated['uuid'],
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],

                    // Gunakan kandang yang sudah diverifikasi
                    'kandang_id' => $kandang->id,

                    // Identitas dari token Sanctum
                    'satpam_id' => $satpam->id,
                    'comid' => $satpam->comid,

                    'std_temp' => $validated['std_temp'] ?? null,
                    'temperature' => $validated['temperature'] ?? null,
                    'fan_amount' => $validated['fan_amount'] ?? null,
                    'kipas' => $validated['kipas'] ?? null,
                    'is_alarm_on' => $validated['is_alarm_on'] ?? null,
                    'is_lamp_on' => $validated['is_lamp_on'] ?? null,
                    'note' => $validated['note'] ?? null,
                    'foto' => $photoPath,
                    'latitude' => $validated['latitude'] ?? null,
                    'longitude' => $validated['longitude'] ?? null,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Antisipasi dua request dengan UUID yang sama
                $existing = PatroliKandang::where('uuid', $validated['uuid'])
                    ->where('comid', $satpam->comid)
                    ->where('satpam_id', $satpam->id)
                    ->first();

                if ($existing) {
                    if ($photoPath) {
                        Storage::disk('public')->delete($photoPath);
                        $photoPath = null;
                    }

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah tersimpan',
                        'data' => $existing,
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data patroli tersimpan',
                'data' => $patroli,
            ]);
        } catch (\Throwable $th) {

            // Hapus foto jika proses penyimpanan gagal
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            Log::error('Sync patroli kandang gagal', [
                'uuid' => $request->uuid,
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }




    public function getDataKandang(Request $request)
    {
        // Ambil Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        try {
            // Ambil kandang aktif milik perusahaan Satpam
            $data = Kandang::where('comid', $satpam->comid)
                ->where('is_active', 1)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $th) {

            Log::error('Gagal mengambil data kandang', [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data kandang',
            ], 500);
        }
    }



    public function getDataEkspedisi(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        try {
            $data = Ekspedisi::where('comid', $satpam->comid)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $th) {
            Log::error('Gagal mengambil data ekspedisi', [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data ekspedisi',
            ], 500);
        }
    }




    public function getDataJenisBox(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        try {
            $data = DocBoxOption::where('comid', $satpam->comid)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $th) {
            Log::error('Gagal mengambil data jenis box', [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data jenis box',
            ], 500);
        }
    }



    public function getDataMesin(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        try {
            $data = Mesin::where('comid', $satpam->comid)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $th) {
            Log::error('Gagal mengambil data mesin', [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data mesin',
            ], 500);
        }
    }



    public function syncSuhuKandang(Request $request)
    {
        // Ambil identitas Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required|integer',
            'std_temp' => 'nullable',
            'temperature' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID milik Satpam yang sedang login
            $existing = KandangSuhu::where('uuid', $validated['uuid'])
                ->where('comid', $satpam->comid)
                ->where('satpam_id', $satpam->id)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            // Pastikan kandang milik perusahaan Satpam
            $kandang = Kandang::where('id', $validated['kandang_id'])
                ->where('comid', $satpam->comid)
                ->first();

            if (!$kandang) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kandang tidak ditemukan atau bukan milik perusahaan Anda',
                ], 422);
            }

            // Proses foto
            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangSuhu::create([
                    'uuid' => $validated['uuid'],
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],
                    'kandang_id' => $kandang->id,

                    // Identitas dari token
                    'satpam_id' => $satpam->id,
                    'comid' => $satpam->comid,

                    'std_temp' => $validated['std_temp'] ?? null,
                    'temperature' => $validated['temperature'] ?? null,
                    'note' => $validated['note'] ?? null,
                    'foto' => $photoPath,
                    'latitude' => $validated['latitude'] ?? null,
                    'longitude' => $validated['longitude'] ?? null,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Antisipasi request sync bersamaan
                $existing = KandangSuhu::where('uuid', $validated['uuid'])
                    ->where('comid', $satpam->comid)
                    ->where('satpam_id', $satpam->id)
                    ->first();

                if ($existing) {
                    if ($photoPath) {
                        Storage::disk('public')->delete($photoPath);
                        $photoPath = null;
                    }

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah tersimpan',
                        'data' => $existing,
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data patroli tersimpan',
                'data' => $patroli,
            ]);
        } catch (\Throwable $th) {

            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            Log::error('Sync suhu kandang gagal', [
                'uuid' => $request->uuid,
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }




    public function syncKipasKandang(Request $request)
    {
        // Ambil identitas Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required|integer',
            'kipas' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID milik Satpam yang sedang login
            $existing = KandangKipas::where('uuid', $validated['uuid'])
                ->where('comid', $satpam->comid)
                ->where('satpam_id', $satpam->id)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            // Pastikan kandang milik perusahaan Satpam
            $kandang = Kandang::where('id', $validated['kandang_id'])
                ->where('comid', $satpam->comid)
                ->first();

            if (!$kandang) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kandang tidak ditemukan atau bukan milik perusahaan Anda',
                ], 422);
            }

            // Proses foto
            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangKipas::create([
                    'uuid' => $validated['uuid'],
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],
                    'kandang_id' => $kandang->id,

                    // Identitas dari token Sanctum
                    'satpam_id' => $satpam->id,
                    'comid' => $satpam->comid,

                    'kipas' => $validated['kipas'] ?? null,
                    'note' => $validated['note'] ?? null,
                    'foto' => $photoPath,
                    'latitude' => $validated['latitude'] ?? null,
                    'longitude' => $validated['longitude'] ?? null,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Antisipasi request bersamaan dengan UUID yang sama
                $existing = KandangKipas::where('uuid', $validated['uuid'])
                    ->where('comid', $satpam->comid)
                    ->where('satpam_id', $satpam->id)
                    ->first();

                if ($existing) {
                    if ($photoPath) {
                        Storage::disk('public')->delete($photoPath);
                        $photoPath = null;
                    }

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah tersimpan',
                        'data' => $existing,
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data patroli tersimpan',
                'data' => $patroli,
            ]);
        } catch (\Throwable $th) {

            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            Log::error('Sync kipas kandang gagal', [
                'uuid' => $request->uuid,
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }





    public function syncAlarmKandang(Request $request)
    {
        // Ambil identitas Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required|integer',
            'is_alarm_on' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID milik Satpam yang sedang login
            $existing = KandangAlarm::where('uuid', $validated['uuid'])
                ->where('comid', $satpam->comid)
                ->where('satpam_id', $satpam->id)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            // Pastikan kandang milik perusahaan Satpam
            $kandang = Kandang::where('id', $validated['kandang_id'])
                ->where('comid', $satpam->comid)
                ->first();

            if (!$kandang) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kandang tidak ditemukan atau bukan milik perusahaan Anda',
                ], 422);
            }

            // Proses foto
            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangAlarm::create([
                    'uuid' => $validated['uuid'],
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],
                    'kandang_id' => $kandang->id,

                    // Identitas dari token Sanctum
                    'satpam_id' => $satpam->id,
                    'comid' => $satpam->comid,

                    'is_alarm_on' => ($validated['is_alarm_on'] ?? null) == 'true' ? 1 : 0,
                    'note' => $validated['note'] ?? null,
                    'foto' => $photoPath,
                    'latitude' => $validated['latitude'] ?? null,
                    'longitude' => $validated['longitude'] ?? null,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Antisipasi request bersamaan dengan UUID yang sama
                $existing = KandangAlarm::where('uuid', $validated['uuid'])
                    ->where('comid', $satpam->comid)
                    ->where('satpam_id', $satpam->id)
                    ->first();

                if ($existing) {
                    if ($photoPath) {
                        Storage::disk('public')->delete($photoPath);
                        $photoPath = null;
                    }

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah tersimpan',
                        'data' => $existing,
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data patroli tersimpan',
                'data' => $patroli,
            ]);
        } catch (\Throwable $th) {

            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            Log::error('Sync alarm kandang gagal', [
                'uuid' => $request->uuid,
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }




    public function syncLampuKandang(Request $request)
    {
        // Ambil identitas Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required|integer',
            'is_lamp_on' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID milik Satpam yang sedang login
            $existing = KandangLampu::where('uuid', $validated['uuid'])
                ->where('comid', $satpam->comid)
                ->where('satpam_id', $satpam->id)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            // Pastikan kandang milik perusahaan Satpam
            $kandang = Kandang::where('id', $validated['kandang_id'])
                ->where('comid', $satpam->comid)
                ->first();

            if (!$kandang) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kandang tidak ditemukan atau bukan milik perusahaan Anda',
                ], 422);
            }

            // Proses foto
            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangLampu::create([
                    'uuid' => $validated['uuid'],
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],
                    'kandang_id' => $kandang->id,

                    // Identitas dari token Sanctum
                    'satpam_id' => $satpam->id,
                    'comid' => $satpam->comid,

                    'is_lamp_on' => ($validated['is_lamp_on'] ?? null) == 'true' ? 1 : 0,
                    'note' => $validated['note'] ?? null,
                    'foto' => $photoPath,
                    'latitude' => $validated['latitude'] ?? null,
                    'longitude' => $validated['longitude'] ?? null,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Antisipasi request bersamaan dengan UUID yang sama
                $existing = KandangLampu::where('uuid', $validated['uuid'])
                    ->where('comid', $satpam->comid)
                    ->where('satpam_id', $satpam->id)
                    ->first();

                if ($existing) {
                    if ($photoPath) {
                        Storage::disk('public')->delete($photoPath);
                        $photoPath = null;
                    }

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah tersimpan',
                        'data' => $existing,
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data patroli tersimpan',
                'data' => $patroli,
            ]);
        } catch (\Throwable $th) {

            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            Log::error('Sync lampu kandang gagal', [
                'uuid' => $request->uuid,
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }



    public function syncDocReport(Request $request)
    {
        // Ambil identitas Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        // Validasi tetap seperti sebelumnya,
        // satpam_id dan comid tidak lagi diambil dari request
        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'jumlah' => 'required',
            'ekspedisi_id' => 'required',
            'tujuan' => 'nullable',
            'no_polisi' => 'nullable',
            'jenis' => 'required',
            'note' => 'nullable|string',
            'input_date' => 'required',
            'total_ekor' => 'nullable',
            'nama_supir' => 'nullable',
            'nomor_segel' => 'nullable',
            'doc_box_option' => 'nullable|string',
            'foto' => 'nullable|array|max:5',
            'foto.*' => 'file|image|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPaths = [];

        try {
            // Cek UUID duplikat berdasarkan Satpam yang login
            $existing = DocChick::where('uuid', $validated['uuid'])
                ->where('satpam_id', $satpam->id)
                ->where('comid', $satpam->comid)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah disinkronkan',
                ]);
            }

            // Upload foto
            if ($request->hasFile('foto')) {
                foreach ($request->file('foto') as $file) {
                    $photoPaths[] = $this->storeOptimizedPhoto($file, 'doc');
                }
            }

            try {
                $doc = DocChick::create([
                    'uuid' => $validated['uuid'],
                    'tanggal' => $validated['tanggal'],
                    'jam' => $validated['jam'],

                    // Identitas dari token Sanctum
                    'satpam_id' => $satpam->id,

                    'jumlah' => $validated['jumlah'],
                    'ekspedisi_id' => $validated['ekspedisi_id'],
                    'tujuan' => $validated['tujuan'] ?? null,
                    'no_polisi' => $validated['no_polisi'] ?? null,
                    'jenis' => $validated['jenis'],
                    'note' => $validated['note'] ?? null,

                    // Company ID dari token Sanctum
                    'comid' => $satpam->comid,

                    'input_date' => $validated['input_date'],
                    'total_ekor' => $validated['total_ekor'] ?? null,
                    'nama_supir' => $validated['nama_supir'] ?? null,
                    'nomor_segel' => $validated['nomor_segel'] ?? null,
                    'doc_box_option' => $validated['doc_box_option'] ?? null,
                    'foto' => json_encode($photoPaths),
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Jika terjadi duplikat UUID, cek kembali data
                $existing = DocChick::where('uuid', $validated['uuid'])
                    ->where('satpam_id', $satpam->id)
                    ->where('comid', $satpam->comid)
                    ->first();

                if ($existing) {
                    // Hapus foto yang sudah terlanjur diupload
                    foreach ($photoPaths as $path) {
                        Storage::disk('public')->delete($path);
                    }

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah disinkronkan',
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data berhasil disinkronkan',
                'data' => $doc,
            ]);
        } catch (\Throwable $th) {

            // Bersihkan foto jika penyimpanan gagal
            foreach ($photoPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            Log::error('Sync Doc Report Error: ' . $th->getMessage(), [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'uuid' => $validated['uuid'] ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menyinkronkan data',
                'error' => $th->getMessage(),
            ], 500);
        }
    }



    public function jadwalPatroli(Request $request)
    {
        // Ambil identitas Satpam dari token Sanctum
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        try {
            // Ambil jadwal aktif berdasarkan perusahaan dari token
            $active = JadwalPatroli::where('comid', $satpam->comid)
                ->where('is_active', 1)
                ->first();

            if (!$active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada jadwal patroli aktif',
                ]);
            }

            $data = JadwalPatroliDetail::where('patroli_id', $active->id)
                ->whereHas('location', function ($q) use ($satpam) {
                    $q->where('is_active', 1)
                        ->where('comid', $satpam->comid);
                })
                ->get();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $th) {

            Log::error('Ambil jadwal patroli gagal', [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'error' => $th->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }
    

    private function storeOptimizedPhoto(UploadedFile $file, string $directory): string
    {
        $manager = new ImageManager(new Driver());

        // Baca gambar
        $image = $manager->read($file->getRealPath());

        // Maksimal 1280 x 1280, tanpa memperbesar gambar kecil
        $image->scaleDown(width: 1280, height: 1280);

        // Siapkan folder penyimpanan
        Storage::disk('public')->makeDirectory($directory);

        // Nama file unik
        $filename = Str::uuid()->toString() . '.jpg';
        $path = $directory . '/' . $filename;

        // Simpan sebagai JPG kualitas 80
        $image->toJpeg(quality: 80)
            ->save(storage_path('app/public/' . $path));

        return $path;
    }
}
