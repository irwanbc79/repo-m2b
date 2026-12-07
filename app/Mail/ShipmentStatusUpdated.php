<?php

namespace App\Mail;

use App\Models\Shipment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ShipmentStatusUpdated extends Mailable
{
    use Queueable, SerializesModels;

    public Shipment $shipment;
    public string $lang;

    /**
     * Create a new message instance.
     */
    public function __construct(Shipment $shipment)
    {
        $this->shipment = $shipment->load(['customer', 'childShipments']);
        // Get language preference from customer, default 'id'
        $this->lang = $this->shipment->customer->preferred_language ?? 'id';
    }

    /**
     * Build the message.
     */
    public function build()
    {
        $latestStatus = $this->shipment->latestStatus()->first();
        $isReExportCompleted = $this->shipment->isCompletedAsReExport();
        $isReExportCase = $this->shipment->isReExportCase();
        $linkedReExport = $this->shipment->childShipments
            ->first(fn ($c) => in_array($c->customs_regime, [Shipment::REGIME_RE_EXPORT_REJECTION, Shipment::REGIME_RE_EXPORT_TEMP], true));

        $displayStatus = $isReExportCase
            ? $this->shipment->getEffectiveStatusLabel($this->lang)
            : ($latestStatus->status ?? $this->shipment->status ?? 'Updated');

        // Dynamic subject based on language & Re-Export status
        if ($isReExportCase) {
            $subject = $this->lang === 'en'
                ? 'Shipment Status Update (Re-Export) - ' . $this->shipment->awb_number
                : 'Pembaruan Status Pengiriman (Re-Ekspor) - ' . $this->shipment->awb_number;
        } else {
            $subject = $this->lang === 'en'
                ? 'Shipment Status Update - ' . $this->shipment->awb_number
                : 'Pembaruan Status Pengiriman - ' . $this->shipment->awb_number;
        }

        return $this->subject($subject)
            ->view('emails.shipment-status-update')
            ->with([
                'customerName' => $this->shipment->customer->company_name ?? 'Valued Customer',
                'awbNumber' => $this->shipment->awb_number,
                'status' => $displayStatus,
                'location' => $latestStatus->location ?? '-',
                'notes' => $latestStatus->notes ?? '',
                'trackingUrl' => route('customer.shipment.show', $this->shipment->id),
                'origin' => $this->shipment->origin ?? '-',
                'destination' => $this->shipment->destination ?? '-',
                'lang' => $this->lang,
                'isReExportCase' => $isReExportCase,
                'isReExportCompleted' => $isReExportCompleted,
                'regimeLabel' => $this->shipment->getCustomsRegimeLabel(),
                'customsRef' => $this->shipment->customs_reference_number ?: ($linkedReExport?->customs_reference_number),
                'linkedReExportAwb' => $linkedReExport?->awb_number,
            ]);
    }
}
