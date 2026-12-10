<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class AdminModuleController extends Controller
{
    public function deliveryOrders(Request $request)
    {
        return $this->renderModule($request, 'delivery-orders', 'Delivery Order', 'OPERASIONAL / DELIVERY ORDER');
    }

    public function tracking(Request $request)
    {
        return $this->renderModule($request, 'trips', 'Live GPS & Bukti Foto', 'OPERASIONAL / LIVE TRACKING');
    }

    public function chat(Request $request)
    {
        return $this->renderModule($request, 'chat', 'Chat Supir Operasional', 'OPERASIONAL / CHAT SUPIR');
    }

    public function drivers(Request $request)
    {
        return $this->renderModule($request, 'drivers', 'Master Supir', 'MASTER DATA / SUPIR');
    }

    public function units(Request $request)
    {
        return $this->renderModule($request, 'units', 'Master Unit', 'MASTER DATA / ARMADA');
    }

    public function customers(Request $request)
    {
        return $this->renderModule($request, 'customers', 'Master Customer', 'MASTER DATA / CUSTOMER');
    }

    public function invoices(Request $request)
    {
        return $this->renderModule($request, 'invoices', 'Invoice', 'KEUANGAN / INVOICE');
    }

    public function reports(Request $request)
    {
        return $this->renderModule($request, 'reports', 'Laporan Operasional', 'LAPORAN / OPERASIONAL');
    }

    public function maintenances(Request $request)
    {
        return $this->renderModule($request, 'maintenances', 'Transaksi Maintenance', 'BENGKEL / MAINTENANCE');
    }

    public function fleetStatus(Request $request)
    {
        return $this->renderModule($request, 'fleet-status', 'Status Armada & Kunci Unit', 'BENGKEL / STATUS ARMADA');
    }

    public function maintenanceHistory(Request $request)
    {
        return $this->renderModule($request, 'maintenance-history', 'Riwayat Servis & Sparepart', 'BENGKEL / RIWAYAT SERVIS');
    }

    private function renderModule(Request $request, string $modulePage, string $title, string $kicker)
    {
        $role = $request->user()->role;

        return view('admin.dashboard', [
            'pageRole' => $role,
            'initialPage' => $modulePage,
            'pageTitle' => $title,
            'pageKicker' => $kicker,
            'pendingCount' => $role === 'super_admin'
                ? User::query()->where('status', 'pending')->whereIn('role', ['admin', 'mekanik', 'supir'])->count()
                : 0,
        ]);
    }
}
