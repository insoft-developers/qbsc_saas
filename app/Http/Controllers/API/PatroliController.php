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

class PatroliController extends Controller
{

    public function sendPatrolitoServer(Request $request)
    {
        $request->validate([
            'id' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'location_id' => 'required',
            'location_code' => 'required',
            'satpam_id' => 'required',
            'latitude' => 'required',
            'longitude' => 'required',
            'note' => 'nullable|string',
            'comid' => 'required',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
            'jam_awal_patroli' => 'nullable',
            'jam_akhir_patroli' => 'nullable'
        ]);

        $photoPath = null;

        try {
            // Cek UUID sebelum memproses foto
            $existing = Patroli::where('uuid', $request->id)->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            $lokasi = Lokasi::find($request->location_id);

            if (!$lokasi) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lokasi tidak ditemukan',
                ], 422);
            }



            if ($request->hasFile('photo')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('photo'),
                    'patroli'
                );
            }

            try {
                $patroli = Patroli::create([
                    'uuid' => $request->id,
                    'tanggal' => $request->tanggal,
                    'jam' => $request->jam,
                    'jam_awal' => $lokasi->jam_awal,
                    'jam_akhir' => $lokasi->jam_akhir,
                    'location_id' => $request->location_id,
                    'location_code' => $request->location_code,
                    'satpam_id' => $request->satpam_id,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'note' => $request->note,
                    'comid' => $request->comid,
                    'photo_path' => $photoPath,
                    'jam_awal_patroli' => $request->jam_awal_patroli,
                    'jam_akhir_patroli' => $request->jam_akhir_patroli,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Jika request bersamaan dan UUID sudah masuk,
                // ambil data yang sudah tersimpan.
                $existing = Patroli::where('uuid', $request->id)->first();

                if ($existing) {
                    // Hapus foto hasil upload yang tidak diperlukan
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

            // Hapus foto jika penyimpanan database gagal
            if (!empty($photoPath)) {
                Storage::disk('public')->delete($photoPath);
            }

            \Illuminate\Support\Facades\Log::error(
                'Sync patroli gagal',
                [
                    'uuid' => $request->id,
                    'error' => $th->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }



    public function patroliKandangToServer(Request $request)
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required',
            'satpam_id' => 'required',
            'std_temp' => 'nullable',
            'temperature' => 'nullable',
            'fan_amount' => 'nullable',
            'kipas' => 'nullable',
            'is_alarm_on' => 'nullable',
            'is_lamp_on' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'comid' => 'required',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID sebelum memproses foto
            $existing = PatroliKandang::where('uuid', $request->uuid)->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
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
                    'uuid' => $request->uuid,
                    'tanggal' => $request->tanggal,
                    'jam' => $request->jam,
                    'kandang_id' => $request->kandang_id,
                    'satpam_id' => $request->satpam_id,
                    'std_temp' => $request->std_temp,
                    'temperature' => $request->temperature,
                    'fan_amount' => $request->fan_amount,
                    'kipas' => $request->kipas,
                    'is_alarm_on' => $request->is_alarm_on,
                    'is_lamp_on' => $request->is_lamp_on,
                    'note' => $request->note,
                    'foto' => $photoPath,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'comid' => $request->comid,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Tangani dua request dengan UUID yang sama
                $existing = PatroliKandang::where('uuid', $request->uuid)->first();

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

            // Hapus foto jika penyimpanan database gagal
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }

            \Illuminate\Support\Facades\Log::error(
                'Sync patroli kandang gagal',
                [
                    'uuid' => $request->uuid,
                    'error' => $th->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }


    public function getDataKandang(Request $request)
    {
        $request->validate([
            'comid' => 'required',
        ]);

        $data = Kandang::where('comid', $request->comid)->where('is_active', 1)->get();
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function getDataEkspedisi(Request $request)
    {
        $request->validate([
            'comid' => 'required',
        ]);

        $data = Ekspedisi::where('comid', $request->comid)->get();
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }


    public function getDataJenisBox(Request $request)
    {
        $request->validate([
            'comid' => 'required',
        ]);

        $data = DocBoxOption::where('comid', $request->comid)->get();
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function getDataMesin(Request $request)
    {
        $request->validate([
            'comid' => 'required',
        ]);

        $data = Mesin::where('comid', $request->comid)->get();
        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }


    public function syncSuhuKandang(Request $request)
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required',
            'satpam_id' => 'required',
            'std_temp' => 'nullable',
            'temperature' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'comid' => 'required',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID sebelum memproses foto
            $existing = KandangSuhu::where('uuid', $request->uuid)->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            // Pastikan kandang tersedia sebelum upload foto
            $hh = Kandang::find($request->kandang_id);

            if (!$hh) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kandang tidak ditemukan',
                ], 422);
            }

            $comid = $hh->comid;

            // Proses foto
            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangSuhu::create([
                    'uuid' => $request->uuid,
                    'tanggal' => $request->tanggal,
                    'jam' => $request->jam,
                    'kandang_id' => $request->kandang_id,
                    'satpam_id' => $request->satpam_id,
                    'std_temp' => $request->std_temp,
                    'temperature' => $request->temperature,
                    'note' => $request->note,
                    'foto' => $photoPath,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'comid' => $comid,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Tangani request bersamaan dengan UUID yang sama
                $existing = KandangSuhu::where('uuid', $request->uuid)->first();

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

            \Illuminate\Support\Facades\Log::error(
                'Sync suhu kandang gagal',
                [
                    'uuid' => $request->uuid,
                    'error' => $th->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }



    public function syncKipasKandang(Request $request)
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required',
            'satpam_id' => 'required',
            'kipas' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'comid' => 'required',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            // Cek UUID sebelum memproses foto
            $existing = KandangKipas::where('uuid', $request->uuid)->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangKipas::create([
                    'uuid' => $request->uuid,
                    'tanggal' => $request->tanggal,
                    'jam' => $request->jam,
                    'kandang_id' => $request->kandang_id,
                    'satpam_id' => $request->satpam_id,
                    'kipas' => $request->kipas,
                    'note' => $request->note,
                    'foto' => $photoPath,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'comid' => $request->comid,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Tangani request bersamaan dengan UUID yang sama
                $existing = KandangKipas::where('uuid', $request->uuid)->first();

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

            \Illuminate\Support\Facades\Log::error(
                'Sync kipas kandang gagal',
                [
                    'uuid' => $request->uuid,
                    'error' => $th->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }



    public function syncAlarmKandang(Request $request)
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required',
            'satpam_id' => 'required',
            'is_alarm_on' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'comid' => 'required',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            $existing = KandangAlarm::where('uuid', $request->uuid)->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangAlarm::create([
                    'uuid' => $request->uuid,
                    'tanggal' => $request->tanggal,
                    'jam' => $request->jam,
                    'kandang_id' => $request->kandang_id,
                    'satpam_id' => $request->satpam_id,
                    'is_alarm_on' => $request->is_alarm_on == 'true' ? 1 : 0,
                    'note' => $request->note,
                    'foto' => $photoPath,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'comid' => $request->comid,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                $existing = KandangAlarm::where('uuid', $request->uuid)->first();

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

            \Illuminate\Support\Facades\Log::error(
                'Sync alarm kandang gagal',
                [
                    'uuid' => $request->uuid,
                    'error' => $th->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }



    public function syncLampuKandang(Request $request)
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'kandang_id' => 'required',
            'satpam_id' => 'required',
            'is_lamp_on' => 'nullable',
            'note' => 'nullable|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
            'comid' => 'required',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:5120',
        ]);

        $photoPath = null;

        try {
            $existing = KandangLampu::where('uuid', $request->uuid)->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah tersimpan',
                    'data' => $existing,
                ]);
            }

            if ($request->hasFile('foto')) {
                $photoPath = $this->storeOptimizedPhoto(
                    $request->file('foto'),
                    'kandang'
                );
            }

            try {
                $patroli = KandangLampu::create([
                    'uuid' => $request->uuid,
                    'tanggal' => $request->tanggal,
                    'jam' => $request->jam,
                    'kandang_id' => $request->kandang_id,
                    'satpam_id' => $request->satpam_id,
                    'is_lamp_on' => $request->is_lamp_on == 'true' ? 1 : 0,
                    'note' => $request->note,
                    'foto' => $photoPath,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'comid' => $request->comid,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                $existing = KandangLampu::where('uuid', $request->uuid)->first();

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

            \Illuminate\Support\Facades\Log::error(
                'Sync lampu kandang gagal',
                [
                    'uuid' => $request->uuid,
                    'error' => $th->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gagal simpan data',
                'error' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }



    public function syncDocReport(Request $request)
    {
        $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'jam' => 'required',
            'satpam_id' => 'required',
            'jumlah' => 'required',
            'ekspedisi_id' => 'required',
            'tujuan' => 'nullable',
            'no_polisi' => 'nullable',
            'jenis' => 'required',
            'note' => 'nullable|string',
            'comid' => 'required',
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
            // Cek UUID sebelum memproses foto
            $existing = DocChick::where('uuid', $request->uuid)->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Data sudah pernah di sync',
                    'data' => $existing,
                ]);
            }

            // Proses seluruh foto
            if ($request->hasFile('foto')) {
                foreach ($request->file('foto') as $file) {
                    $photoPaths[] = $this->storeOptimizedPhoto(
                        $file,
                        'doc'
                    );
                }
            }

            try {
                $doc = DocChick::create([
                    'uuid' => $request->uuid,
                    'tanggal' => $request->tanggal,
                    'jam' => $request->jam,
                    'satpam_id' => $request->satpam_id,
                    'jumlah' => $request->jumlah,
                    'ekspedisi_id' => $request->ekspedisi_id,
                    'tujuan' => $request->tujuan,
                    'no_polisi' => $request->no_polisi,
                    'jenis' => $request->jenis,
                    'note' => $request->note,
                    'comid' => $request->comid,
                    'input_date' => $request->input_date,
                    'total_ekor' => $request->total_ekor,
                    'nama_supir' => $request->nama_supir,
                    'nomor_segel' => $request->nomor_segel,
                    'doc_box_option' => $request->doc_box_option,
                    'foto' => json_encode($photoPaths),
                ]);
            } catch (\Illuminate\Database\QueryException $e) {

                // Tangani request bersamaan dengan UUID yang sama
                $existing = DocChick::where('uuid', $request->uuid)->first();

                if ($existing) {
                    // Hapus foto yang diunggah oleh request duplikat
                    foreach ($photoPaths as $path) {
                        Storage::disk('public')->delete($path);
                    }

                    $photoPaths = [];

                    return response()->json([
                        'success' => true,
                        'message' => 'Data sudah pernah di sync',
                        'data' => $existing,
                    ]);
                }

                throw $e;
            }

            return response()->json([
                'success' => true,
                'message' => 'Data Doc tersimpan',
                'data' => $doc,
            ]);
        } catch (\Throwable $th) {

            // Bersihkan foto jika penyimpanan gagal
            foreach ($photoPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            \Illuminate\Support\Facades\Log::error(
                'Sync DOC report gagal',
                [
                    'uuid' => $request->uuid,
                    'error' => $th->getMessage(),
                ]
            );

            return response()->json([
                'success' => false,
                'message' => 'Gangguan Server / Offline Mode',
                'error' => 'Gagal simpan data',
            ], 500);
        }
    }



    public function jadwalPatroli(Request $request)
    {
        $request->validate([
            'comid' => 'required',
        ]);

        try {
            $active = JadwalPatroli::where('comid', $request->comid)
                ->where('is_active', 1)
                ->first();

            if (!$active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada jadwal patroli aktif',
                ]);
            }

            $data = JadwalPatroliDetail::where('patroli_id', $active->id)
                ->whereHas('location', function ($q) {
                    $q->where('is_active', 1);
                })
                ->get();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Throwable $th) {

            \Illuminate\Support\Facades\Log::error(
                'Ambil jadwal patroli gagal',
                [
                    'comid' => $request->comid,
                    'error' => $th->getMessage(),
                ]
            );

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
