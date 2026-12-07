<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Traits\ApiAuthTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class NotifController extends Controller
{
    use ApiAuthTrait;

    public function index(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        try {
            $query = Broadcast::with('user')
                ->where('comid', $satpam->comid)
                ->orderByDesc('id')
                ->get();

            $data = [];

            foreach ($query as $key) {
                $pesan = $key->pesan ?? '';

                $data[] = [
                    'id' => $key->id,
                    'judul' => $key->judul,
                    'pesan' => strlen($pesan) > 100
                        ? substr($pesan, 0, 100) . '...'
                        : $pesan,
                    'full_pesan' => $pesan,
                    'pengirim' => $key->user->name ?? '',
                    'waktu' => $key->created_at
                        ? $key->created_at->format('d F Y - H:i')
                        : '',
                    'image' => $key->image,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);

        } catch (\Throwable $th) {

            Log::error('NotifController index gagal: ' . $th->getMessage(), [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }
}
