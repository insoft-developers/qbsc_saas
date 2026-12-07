<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\EmergencyList;
use App\Traits\ApiAuthTrait;
use Illuminate\Http\Request;

class DaruratController extends Controller
{
    use ApiAuthTrait;

    public function index(Request $request)
    {
        $satpam = $this->apiSatpam();

        if (!$satpam || !$satpam->comid) {
            return $this->apiUnauthorized();
        }

        $data = EmergencyList::where('comid', $satpam->comid)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }
}
