<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AbsenLocation;
use App\Models\Absensi;
use App\Models\Lokasi;
use App\Models\Satpam;
use App\Models\SatpamLocation;
use App\Traits\CommonTrait;
use App\Traits\ApiAuthTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ValidateLocationController extends Controller
{
    use CommonTrait, ApiAuthTrait;

    public function testing()
    {
        // Endpoint testing sebaiknya tidak digunakan di produksi.
        return response()->json([
            'success' => false,
            'message' => 'Endpoint testing tidak tersedia.',
        ], 403);
    }

    public function updateCoordinates(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'nama_lokasi' => 'required',
            'qrcode' => 'required',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
        ]);

        $data = Lokasi::where('qrcode', $validated['qrcode'])
            ->where('comid', $satpam->comid)
            ->first();

        if ($data) {
            $data->nama_lokasi = $validated['nama_lokasi'];
            $data->latitude = $validated['lat'];
            $data->longitude = $validated['lng'];
            $data->updated_at = Carbon::now();
            $data->save();

            return response()->json([
                'success' => true,
                'message' => 'Upload Coordinat Berhasil',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Data tidak ditemukan',
        ]);
    }

    public function getDataLocation(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $data = Lokasi::where('comid', $satpam->comid)
            ->where('is_active', 1)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function locationData(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $data = AbsenLocation::where('comid', $satpam->comid)
            ->first();

        if ($data) {
            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Lokasi Absen tidak ditemukan!',
        ]);
    }

    public function updateLastPosition(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid|unique:satpam_locations,uuid',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'accuracy' => 'required|numeric|min:0|max:50',
        ]);

        $satpam->last_latitude = $validated['latitude'];
        $satpam->last_longitude = $validated['longitude'];
        $satpam->last_seen_at = now();
        $satpam->save();

        // Simpan history perjalanan
        SatpamLocation::create([
            'uuid' => $validated['uuid'],
            'satpam_id' => $satpam->id,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'accuracy' => $validated['accuracy'],
            'recorded_at' => now(),
        ]);

        return response()->json([
            'success' => true,
        ]);
    }

    public function updateSatpamLocation(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid|unique:satpam_locations,uuid',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'accuracy' => 'required|numeric|min:0|max:50',
        ]);

        SatpamLocation::create([
            'uuid' => $validated['uuid'],
            'satpam_id' => $satpam->id,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'accuracy' => $validated['accuracy'],
            'recorded_at' => now(),
        ]);

        return response()->json([
            'success' => true,
        ]);
    }

    public function kinerja(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $bulan = date('m');
        $tahun = date('Y');
        $comid = $satpam->comid;

        $satpams = Satpam::with([
            'absensi' => function ($q) use ($bulan, $tahun) {
                $q->whereMonth('tanggal', $bulan)
                    ->whereYear('tanggal', $tahun);
            },
            'patroli' => function ($q) use ($bulan, $tahun) {
                $q->whereMonth('tanggal', $bulan)
                    ->whereYear('tanggal', $tahun);
            },
            'company:id,company_name',
        ])
            ->where('comid', $comid)
            ->orderBy('created_at', 'desc')
            ->get();

        $data = $satpams->map(function ($row) {

            // HADIR
            $hadir = $row->absensi->where('status', 2);

            // TERLAMBAT
            $totalTerlambat = 0;

            foreach ($hadir as $abs) {
                if (strpos($abs->catatan_masuk, 'terlambat') !== false) {
                    preg_match('/\d+/', $abs->catatan_masuk, $m);
                    $totalTerlambat += (int) ($m[0] ?? 0);
                }
            }

            // PULANG CEPAT
            $totalCepatPulang = 0;

            foreach ($hadir as $abs) {
                if (strpos($abs->catatan_keluar, 'pulang lebih cepat') !== false) {
                    preg_match('/\d+/', $abs->catatan_keluar, $m);
                    $totalCepatPulang += (int) ($m[0] ?? 0);
                }
            }

            // PATROLI DI LUAR JADWAL
            $patroliDiluar = $row->patroli
                ->filter(function ($p) {

                    if (empty($p->jam_awal_patroli) || empty($p->jam_akhir_patroli)) {
                        return true;
                    }

                    $jamPatroli = Carbon::createFromFormat('H:i:s', $p->jam);
                    $jamMulai = Carbon::createFromFormat('H:i', $p->jam_awal_patroli);
                    $jamAkhir = Carbon::createFromFormat('H:i', $p->jam_akhir_patroli);

                    return !$jamPatroli->between($jamMulai, $jamAkhir, true);
                })
                ->count();

            return [
                'satpam_id' => $row->id,
                'nama' => $row->name,
                'jabatan' => $row->is_danru ? 'Danru' : 'Anggota',
                'foto' => $row->face_photo_path
                    ? asset('storage/' . $row->face_photo_path)
                    : null,

                'hadir' => $hadir->count(),

                'tepat_waktu' => $hadir
                    ->where('is_terlambat', 0)
                    ->where('is_pulang_cepat', 0)
                    ->count(),

                'terlambat' => [
                    'jumlah' => $hadir->where('is_terlambat', 1)->count(),
                    'menit' => $totalTerlambat,
                ],

                'cepat_pulang' => [
                    'jumlah' => $hadir->where('is_pulang_cepat', 1)->count(),
                    'menit' => $totalCepatPulang,
                ],

                'total_patroli' => $row->patroli->count(),
                'patroli_diluar_jadwal' => $patroliDiluar,

                'company' => $row->company->company_name ?? '',
            ];
        });

        return response()->json([
            'success' => true,
            'periode' => [
                'bulan' => $bulan,
                'tahun' => $tahun,
            ],
            'total_satpam' => $data->count(),
            'data' => $data,
        ]);
    }
}
