<?php

namespace Tests\Unit;

use App\Models\Courier;
use App\Models\SalesOrder;
use App\Support\Sales\HandoverVoice;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HandoverVoiceTest extends TestCase
{
    /** @return array<string, array{0: ?string, 1: ?string, 2: ?string}> */
    public static function couriers(): array
    {
        return [
            'spx' => ['SPX', 'SPX Express (Shopee Express)', 'Shopee'],
            'shopee tanpa kode' => [null, 'Shopee Xpress', 'Shopee'],
            'jnt' => ['JNT', 'J&T Express', 'J N T'],
            'jne' => ['JNE', 'JNE Express', 'J N E'],
            'sicepat' => ['SICEPAT', 'SiCepat Ekspres', 'Si Cepat'],
            'anteraja' => ['ANTERAJA', 'AnterAja', 'Anteraja'],
            'ninja' => ['NINJA', 'Ninja Xpress', 'Ninja'],
            'id express menang atas ide' => ['IDE', 'ID Express', 'I D Express'],
            'pos' => ['POS', 'Pos Indonesia', 'Pos Indonesia'],
            'kata pendek harus berdiri sendiri' => ['PST', 'Posisi Kurir', 'Posisi Kurir'],
            'gosend' => ['GOSEND', 'GoSend', 'Gosend'],
            'grab' => ['GRAB', 'GrabExpress', 'Grab'],
            'tidak dikenal pakai nama lengkap' => ['XYZ', 'Kurir Baru Nusantara', 'Kurir Baru Nusantara'],
            'hanya kode' => ['XYZ', null, 'XYZ'],
            'kosong' => [null, null, null],
        ];
    }

    #[DataProvider('couriers')]
    public function test_courier_name_is_short_and_speakable(?string $code, ?string $name, ?string $expected): void
    {
        $this->assertSame($expected, HandoverVoice::courierName($code, $name));
    }

    public function test_speech_adds_delivery_speed_and_falls_back_without_courier(): void
    {
        $this->assertSame('Shopee', $this->speech('SPX', 'SPX Express', 'Standard'));
        $this->assertSame('Shopee Instan', $this->speech('SPX', 'SPX Express', 'SPX Instant'));
        $this->assertSame('Shopee Same Day', $this->speech('SPX', 'SPX Express', 'SPX Sameday'));
        $this->assertSame('Gosend Instan Prioritas', $this->speech('GOSEND', 'GoSend', 'GoSend Instant Priority'));
        $this->assertSame('Gosend Instan', $this->speech('GOSEND', 'GoSend', null));
        $this->assertSame('Tanpa kurir', $this->speech(null, null, null));
        $this->assertSame('Instan', $this->speech(null, null, 'Instant'));
    }

    private function speech(?string $code, ?string $name, ?string $service): string
    {
        $order = new SalesOrder(['courier_service' => $service]);
        $order->setRelation('courier', $code === null && $name === null ? null : new Courier(['code' => $code, 'name' => $name]));

        return HandoverVoice::for($order);
    }
}
