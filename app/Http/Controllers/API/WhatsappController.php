<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\DocChick;
use App\Models\Kandang;
use App\Models\Patroli;
use App\Traits\ApiAuthTrait;
use Illuminate\Http\Request;

class WhatsappController extends Controller
{
    use ApiAuthTrait;

    public function kandang(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'tanggal' => 'required|date',
            'jam' => 'required|date_format:H:i',
        ]);

        $comid = $satpam->comid;
        $satpam_id = $satpam->id;
        $tanggal = $validated['tanggal'];
        $jam = $validated['jam'];

        $start = $jam . ':00';
        $end = date('H:i:s', strtotime($start . ' +1 hour'));

        $kandangs = Kandang::where('comid', $comid)
            ->select('id', 'name')
            ->with([
                'suhuData' => function ($q) use ($satpam_id, $tanggal, $start, $end) {
                    $q->where('satpam_id', $satpam_id)
                        ->whereDate('tanggal', $tanggal)
                        ->whereTime('jam', '>=', $start)
                        ->whereTime('jam', '<', $end)
                        ->select('id', 'tanggal', 'jam', 'kandang_id', 'temperature');
                },
            ])
            ->with([
                'kipasData' => function ($q) use ($satpam_id, $tanggal, $start, $end) {
                    $q->where('satpam_id', $satpam_id)
                        ->whereDate('tanggal', $tanggal)
                        ->whereTime('jam', '>=', $start)
                        ->whereTime('jam', '<', $end)
                        ->select('id', 'tanggal', 'jam', 'kandang_id', 'kipas', 'foto');
                },
            ])
            ->with([
                'alarmData' => function ($q) use ($satpam_id, $tanggal, $start, $end) {
                    $q->where('satpam_id', $satpam_id)
                        ->whereDate('tanggal', $tanggal)
                        ->whereTime('jam', '>=', $start)
                        ->whereTime('jam', '<', $end)
                        ->select('id', 'tanggal', 'jam', 'kandang_id', 'is_alarm_on');
                },
            ])
            ->with([
                'lampuData' => function ($q) use ($satpam_id, $tanggal, $start, $end) {
                    $q->where('satpam_id', $satpam_id)
                        ->whereDate('tanggal', $tanggal)
                        ->whereTime('jam', '>=', $start)
                        ->whereTime('jam', '<', $end)
                        ->select('id', 'tanggal', 'jam', 'kandang_id', 'is_lamp_on');
                },
            ])
            ->get();

        return response()->json([
            'success' => true,
            'data' => $kandangs,
        ]);
    }

    public function doc(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'tanggal' => 'required|date',
        ]);

        $docs = DocChick::with('ekspedisi')
            ->where('satpam_id', $satpam->id)
            ->where('comid', $satpam->comid)
            ->where('tanggal', $validated['tanggal'])
            ->get();

        return response()->json([
            'success' => true,
            'data' => $docs,
        ]);
    }

    public function patroli(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $validated = $request->validate([
            'tanggal' => 'required|date',
        ]);

        $docs = Patroli::with('lokasi')
            ->where('satpam_id', $satpam->id)
            ->where('comid', $satpam->comid)
            ->where('tanggal', $validated['tanggal'])
            ->orderBy('tanggal', 'desc')
            ->orderBy('jam', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $docs,
        ]);
    }
}
