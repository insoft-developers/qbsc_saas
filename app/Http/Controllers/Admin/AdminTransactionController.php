<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Kandang;
use App\Models\Lokasi;
use App\Models\PaketLangganan;
use App\Models\Pembelian;
use App\Models\Satpam;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

class AdminTransactionController extends Controller
{
    public function table(Request $request)
    {
        if ($request->ajax()) {
            $data = Pembelian::with('company', 'user', 'paket');
            return DataTables::of($data)
                ->addIndexColumn()
                ->addColumn('payment_status', function ($row) {
                    return $row->payment_status === 'PAID' ? '<center><span class="badge bg-success rounded-pill">PAID</span></center>' : '<center><span class="badge bg-danger rounded-pill">' . $row->payment_status . '</span></center>';
                })

                ->addColumn('paket_id', function ($row) {
                    if ($row->paket == null) {
                        return '-';
                    } else {
                        return $row->paket->nama_paket;
                    }
                })
                ->addColumn('userid', function ($row) {
                    return $row->user == null ? '' : $row->user->email ?? '';
                })
                ->addColumn('whatsapp', function ($row) {
                    return $row->user == null ? '' : $row->user->whatsapp ?? '';
                })
                ->addColumn('comid', function ($row) {
                    return $row->company == null ? '' : $row->company->company_name ?? '';
                })
                ->addColumn('amount', function ($row) {
                    return number_format($row->amount);
                })
                ->addColumn('payment_amount', function ($row) {
                    return number_format($row->payment_amount);
                })
                ->addColumn('created_at', function ($row) {
                    return date('d-m-Y', strtotime($row->created_at));
                })
                ->addColumn('action', function ($row) {
                    $button = '';
                    $button .= '<center>';

                    if ($row->payment_status == 'PAID') {
                        $button .= '<button disabled class="me-0 btn btn-insoft btn-success"><i class="bi bi-check-circle"></i></button>';
                    } else {
                        $button .= '<button onclick="payment(' . $row->id . ', 1)" title="Ubah Jadi PAID" class="me-0 btn btn-insoft btn-success"><i class="bi bi-check-circle"></i></button>';
                    }

                    $button .= '<button onclick="deleteData(' . $row->id . ')" title="Hapus Data" class="btn btn-insoft btn-danger"><i class="bi bi-trash3"></i></button>';

                    $button .= '</center>';
                    return $button;
                })
                ->rawColumns(['action', 'payment_status', 'paket_id'])
                ->make(true);
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $view = 'transaction';
        $pakets = PaketLangganan::all();
        $users = User::with('company:id,company_name')->where('level', 'owner')->get();
        return view('admin.transaction.transaction', compact('view', 'pakets', 'users'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $input = $request->all();
        $validated = $request->validate([
            'userid' => 'required',
            'paket_id' => 'required',
            'payment_status' => 'required',
            'payment_date' => 'required_if:payment_status,PAID',
            'note' => 'required_if:payment_status,PAID',
            'reference' => 'required_if:payment_status,PAID',
        ]);

        $input['invoice'] = time() . '';
        $input['payment_with'] = $input['note'];
        $pakets = PaketLangganan::find($input['paket_id']);
        $input['amount'] = $pakets->harga;
        $input['payment_amount'] = $input['payment_status'] == 'PAID' ? $pakets->harga : null;
        $users = User::find($input['userid']);
        $input['comid'] = $users->company_id;
        $input['payment_date'] = $request->payment_date . ' ' . date('H:i:s');

        $beli = Pembelian::create($input);


        $pembelian_id = $beli->id;

        if ($beli->payment_status == 'PAID') {

            $beli->payment_date = $request->payment_date
                ? $request->payment_date . ' ' . date('H:i:s')
                : Carbon::now();

            $beli->save();

            $this->activate_purchase($beli);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sukses',
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id) {}

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id) {}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        return Pembelian::destroy($id);
    }

    public function paid(Request $request)
    {
        $pembelian = Pembelian::findOrFail($request->id);

        // Jangan memproses pembayaran yang sudah PAID lagi
        // agar masa aktif tidak bertambah dua kali.
        if ($pembelian->payment_status == 'PAID') {
            return response()->json([
                'success' => false,
                'message' => 'Transaksi sudah dibayar sebelumnya.',
            ], 422);
        }

        $paket = PaketLangganan::findOrFail($pembelian->paket_id);

        $pembelian->payment_with = 'Admin Payment';
        $pembelian->payment_amount = $paket->harga;
        $pembelian->payment_date = Carbon::now();
        $pembelian->payment_status = 'PAID';
        $pembelian->reference = time() . '';
        $pembelian->save();

        // Hitung dan simpan expired_at serta expired_date
        $this->activate_purchase($pembelian);

        return response()->json([
            'success' => true,
            'message' => 'Sukses',
        ]);
    }

    protected function setting_feature($active_id, $new_id, $comid)
    {
        // Ambil data paket lama (bisa null jika perusahaan belum memiliki paket)
        $paket_lama = $active_id
            ? PaketLangganan::find($active_id)
            : null;

        // Paket baru wajib ditemukan
        $paket_baru = PaketLangganan::findOrFail($new_id);

        // Jika paket lama dan baru sama, tidak perlu update fitur
        if ($active_id !== null && (int) $active_id === (int) $new_id) {
            return;
        }

        // Nilai fitur paket lama
        $jumlah_satpam_lama = $paket_lama->jumlah_satpam ?? 0;
        $jumlah_lokasi_lama = $paket_lama->jumlah_lokasi ?? 0;
        $jumlah_user_lama = $paket_lama->jumlah_user_admin ?? 0;
        $jumlah_farm_lama = $paket_lama->jumlah_farm ?? 0;

        // Nilai fitur paket baru
        $jumlah_satpam_baru = $paket_baru->jumlah_satpam ?? 0;
        $jumlah_lokasi_baru = $paket_baru->jumlah_lokasi ?? 0;
        $jumlah_user_baru = $paket_baru->jumlah_user_admin ?? 0;
        $jumlah_farm_baru = $paket_baru->jumlah_farm ?? 0;

        // Ambil data company
        $company = Company::findOrFail($comid);

        /*
     * Update batas jumlah satpam
     */
        if ($jumlah_satpam_baru > $jumlah_satpam_lama) {
            // Paket baru memberikan tambahan kapasitas
            $company->jumlah_satpam = $jumlah_satpam_baru;
        } elseif ($jumlah_satpam_baru < $jumlah_satpam_lama) {
            // Jika kapasitas paket baru lebih kecil
            $company->jumlah_satpam = $jumlah_satpam_baru;
        }

        /*
     * Update batas jumlah lokasi
     */
        if ($jumlah_lokasi_baru != $jumlah_lokasi_lama) {
            $company->jumlah_lokasi = $jumlah_lokasi_baru;
        }

        /*
     * Update batas jumlah user admin
     */
        if ($jumlah_user_baru != $jumlah_user_lama) {
            $company->jumlah_user_admin = $jumlah_user_baru;
        }

        /*
     * Update batas jumlah farm
     */
        if ($jumlah_farm_baru != $jumlah_farm_lama) {
            $company->jumlah_farm = $jumlah_farm_baru;
        }

        $company->save();
    }


    protected function activate_purchase(Pembelian $pembelian)
    {
        $paket = PaketLangganan::findOrFail($pembelian->paket_id);
        $company = Company::findOrFail($pembelian->comid);

        // Paket perusahaan saat ini
        $active_id = $company->paket_id;

        // Paket gratis ID 13 dan 14, atau belum memiliki paket
        $isFreeOrNull = is_null($active_id) ||
            in_array((int) $active_id, [13, 14], true);

        $today = Carbon::today();

        $currentExpired = $company->expired_date
            ? Carbon::parse($company->expired_date)->startOfDay()
            : null;

        // Tentukan tanggal dasar perhitungan
        if (
            $isFreeOrNull ||
            !$currentExpired ||
            $currentExpired->lt($today)
        ) {
            // Pembelian pertama, paket gratis, atau sudah expired
            $baseDate = $today;
        } else {
            // Paket berbayar masih aktif, gunakan expired lama
            $baseDate = $currentExpired;
        }

        // Hitung expired sesuai periode paket baru
        if ($paket->periode == 1) {
            $expiredDate = $baseDate->copy()
                ->addMonthNoOverflow();
        } elseif ($paket->periode == 2) {
            $expiredDate = $baseDate->copy()
                ->addYearNoOverflow();
        } else {
            throw new \Exception('Periode paket tidak valid');
        }

        $expiredDate = $expiredDate->format('Y-m-d');

        // Simpan tanggal expired ke transaksi pembelian
        $pembelian->expired_at = $expiredDate;
        $pembelian->save();

        // Simpan tanggal expired ke perusahaan
        $company->paket_id = $pembelian->paket_id;
        $company->expired_date = $expiredDate;
        $company->is_active = 1;
        $company->save();

        // Sesuaikan fitur paket
        $this->setting_feature(
            $active_id,
            $pembelian->paket_id,
            $pembelian->comid
        );
    }
}
