<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\Trip;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WaybillController extends Controller
{
    public function show(Request $request, DeliveryOrder $deliveryOrder)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
        $trip = $deliveryOrder->trips()->with(['unit', 'driver.user', 'container', 'creator', 'deliveryOrderItem'])->latest('trips.id')->first();

        return $this->stream($deliveryOrder, $trip);
    }

    public function showTrip(Request $request, Trip $trip)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
        $trip->load(['deliveryOrderItem.deliveryOrder.customer', 'unit', 'driver.user', 'container', 'creator']);

        return $this->stream($trip->deliveryOrderItem->deliveryOrder, $trip);
    }

    public function signedTrip(Trip $trip)
    {
        $trip->load(['deliveryOrderItem.deliveryOrder.customer', 'unit', 'driver.user', 'container', 'creator']);

        return $this->stream($trip->deliveryOrderItem->deliveryOrder, $trip);
    }

    public function externalDocument(DeliveryOrder $deliveryOrder)
    {
        abort_unless($deliveryOrder->file_do_perusahaan, 404);
        abort_unless(Storage::disk('public')->exists($deliveryOrder->file_do_perusahaan), 404);

        $path = Storage::disk('public')->path($deliveryOrder->file_do_perusahaan);
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf', 'jpg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            default => 'application/octet-stream',
        };

        return response()->file($path, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function stream(DeliveryOrder $order, ?Trip $trip = null)
    {
        $order->loadMissing(['customer', 'items']);
        if ($trip) {
            $trip->loadMissing(['unit', 'driver.user', 'container', 'creator']);
        }
        $svgLogo = public_path('images/pjl-logo.svg');
        $pngLogo = public_path('images/logo-pjl.png');
        $logoDataUri = is_file($svgLogo)
            ? 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($svgLogo))
            : null;
        $pdf = Pdf::loadView('pdf.waybill', [
            'order' => $order,
            'trip' => $trip,
            'logoPath' => is_file($pngLogo) ? $pngLogo : null,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4', 'portrait');
        $filename = 'SuratJalan_'.($trip?->no_surat_jalan_pjl ?: $order->nomor_do ?: $order->number).'.pdf';
        if (! $trip) return $pdf->stream($filename);

        $path = 'waybills/'.Str::slug($trip->no_surat_jalan_pjl ?: $filename).'.pdf';
        if ($trip->file_sj_pjl_pdf === $path && Storage::disk('public')->exists($trip->file_sj_pjl_pdf)) {
            return response()->file(Storage::disk('public')->path($trip->file_sj_pjl_pdf), ['Content-Type' => 'application/pdf']);
        }

        $contents = $pdf->output();
        Storage::disk('public')->put($path, $contents);
        $trip->update(['file_sj_pjl_pdf' => $path]);

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename='.$filename.'',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
