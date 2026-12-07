<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Satpam;
use App\Traits\ApiAuthTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LaporanAnggotaController extends Controller
{
    use ApiAuthTrait;

    public function absensi(Request $request)
    {
        $satpamLogin = $this->apiSatpam();

        if (!$satpamLogin || !$satpamLogin->comid) {
            return $this->apiUnauthorized();
        }

        try {
            $satpams = DB::table('satpams as s')
                ->leftJoin('absensis as a', function ($join) {
                    $join->on(
                        'a.id',
                        '=',
                        DB::raw('(
                            SELECT a2.id
                            FROM absensis a2
                            WHERE a2.satpam_id = s.id
                            ORDER BY a2.created_at DESC, a2.id DESC
                            LIMIT 1
                        )')
                    );
                })
                ->select(
                    's.id',
                    's.name',
                    's.whatsapp',
                    's.face_photo_path',
                    'a.tanggal',
                    'a.jam_masuk',
                    'a.jam_keluar',
                    'a.status'
                )
                ->where('s.comid', $satpamLogin->comid)
                ->orderBy('a.status', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $satpams,
            ]);

        } catch (\Throwable $th) {

            Log::error('Laporan anggota absensi gagal: ' . $th->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }
}
