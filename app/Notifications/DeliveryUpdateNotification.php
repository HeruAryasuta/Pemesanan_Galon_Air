<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class DeliveryUpdateNotification extends Notification
{
    public function __construct(
        private readonly string $event,
        private readonly string $title,
        private readonly string $message,
        private readonly int $orderId,
    ) {}

    public static function statusChanged(Order $order, string $status): self
    {
        $statusLabels = [
            'assigned' => 'sudah dijadwalkan',
            'in_transit' => 'sedang dalam pengantaran',
            'delivered' => 'telah selesai diantarkan',
            'failed' => 'tidak dapat dilanjutkan',
        ];
        $statusLabel = $statusLabels[$status] ?? 'diperbarui';

        return new self(
            'delivery_status_changed',
            'Status pengiriman diperbarui',
            "Pengiriman pesanan #{$order->id} {$statusLabel}.",
            $order->id,
        );
    }

    public static function scheduled(Order $order, string $deliveryDate): self
    {
        $orderDate = self::orderDate($order);
        $formattedDeliveryDate = self::formatDate($deliveryDate);

        if ($orderDate !== null && $orderDate !== Carbon::parse($deliveryDate)->toDateString()) {
            return new self(
                'delivery_scheduled',
                'Mohon maaf, jadwal pengiriman berubah',
                self::apologyMessage($order, $orderDate, $deliveryDate, $orderDate),
                $order->id,
            );
        }

        return new self(
            'delivery_scheduled',
            'Pengiriman dijadwalkan',
            "Pesanan #{$order->id} dijadwalkan untuk dikirim pada ".$formattedDeliveryDate.'.',
            $order->id,
        );
    }

    public static function routeUpdated(Order $order, string $deliveryDate): self
    {
        return new self(
            'delivery_route_updated',
            'Rute pengantaran diperbarui',
            "Rute kurir untuk pesanan #{$order->id} diperbarui. Jadwal pengiriman tetap pada ".self::formatDate($deliveryDate).'.',
            $order->id,
        );
    }

    public static function rescheduled(Order $order, string $oldDate, string $newDate): self
    {
        $orderDate = self::orderDate($order);

        return new self(
            'delivery_date_changed',
            'Mohon maaf, jadwal pengiriman berubah',
            self::apologyMessage($order, $oldDate, $newDate, $orderDate),
            $order->id,
        );
    }

    public static function scheduleRemoved(Order $order): self
    {
        return new self(
            'delivery_schedule_removed',
            'Jadwal pengiriman berubah',
            "Jadwal pengiriman pesanan #{$order->id} perlu disusun ulang. Tanggal baru akan diinformasikan setelah dijadwalkan.",
            $order->id,
        );
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'title' => $this->title,
            'message' => $this->message,
            'order_id' => $this->orderId,
        ];
    }

    private static function formatDate(string $date): string
    {
        return Carbon::parse($date)->locale('id')->translatedFormat('d F Y');
    }

    private static function orderDate(Order $order): ?string
    {
        return ($order->ordered_at ?? $order->created_at)
            ?->timezone(config('app.display_timezone'))
            ->toDateString();
    }

    private static function apologyMessage(Order $order, string $previousDate, string $newDate, ?string $orderDate): string
    {
        $previousDateLabel = self::formatDateReference($previousDate);
        $newDateLabel = self::formatDate($newDate);
        $orderDateNote = $orderDate !== null && $orderDate !== Carbon::parse($newDate)->toDateString()
            ? ' Jadwal baru ini berbeda dari tanggal Anda memesan ('.self::formatDate($orderDate).').'
            : '';

        return "Mohon maaf, pengiriman pesanan #{$order->id} tidak dapat dilakukan pada {$previousDateLabel} karena kendala operasional. Jadwal baru ditetapkan pada {$newDateLabel}.{$orderDateNote} Silakan hubungi kami untuk informasi lebih lanjut; jika jadwal baru tidak sesuai, Anda dapat membatalkan pesanan melalui halaman detail pesanan.";
    }

    private static function formatDateReference(string $date): string
    {
        $date = Carbon::parse($date);
        $formattedDate = $date->locale('id')->translatedFormat('d F Y');

        return $date->toDateString() === Carbon::now(config('app.display_timezone'))->toDateString()
            ? "hari ini ({$formattedDate})"
            : $formattedDate;
    }
}
