<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\LaporanSituasi;
use App\Services\FcmService;
use App\Traits\ApiAuthTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class LaporanSituasiController extends Controller
{
    use ApiAuthTrait;

    public function laporan_situasi(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'uuid' => 'required|uuid',
            'tanggal' => 'required|date',
            'laporan' => 'required|string',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:10240',
        ]);

        $photoPath = null;

        try {
            if ($request->hasFile('foto')) {
                $file = $request->file('foto');

                $manager = new ImageManager(new Driver());
                $image = $manager->read($file->getRealPath());

                if ($image->width() > 1280) {
                    $image->scale(width: 1280);
                }

                $folder = storage_path('app/public/situasi');

                if (!file_exists($folder)) {
                    mkdir($folder, 0755, true);
                }

                $filename = uniqid() . '_' . time() . '.jpg';
                $savePath = $folder . '/' . $filename;

                $image->toJpeg(80)->save($savePath);

                $photoPath = 'situasi/' . $filename;
            }

            // Data identitas tidak diambil dari request
            $result = LaporanSituasi::create([
                'uuid' => $validated['uuid'],
                'tanggal' => $validated['tanggal'],
                'laporan' => $validated['laporan'],
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
                'foto' => $photoPath,
            ]);

            // Kirim notifikasi ke BOS perusahaan yang sesuai
            $topic = 'qbsc_bos_' . $satpam->comid;
            $title = 'Laporan Situasi';
            $body = $validated['laporan'];

            $this->send($topic, $title, $body);

            return response()->json([
                'success' => true,
                'message' => 'Laporan situasi berhasil disimpan.',
                'data' => $result,
            ]);

        } catch (\Throwable $th) {

            Log::error('Laporan Situasi gagal: ' . $th->getMessage(), [
                'satpam_id' => $satpam->id,
                'comid' => $satpam->comid,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gangguan Server/Offline Mode',
            ], 500);
        }
    }

    protected function send($topic, $title, $body)
    {
        $fcm = new FcmService();

        return $fcm->sendToTopic($topic, $title, $body, [
            'comid' => $topic,
        ]);
    }
}
