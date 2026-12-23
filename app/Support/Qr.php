<?php

namespace App\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

class Qr
{
    /** An image for a PDF. */
    public static function image(string $text): string
    {
        return 'data:image/png;base64,'.base64_encode((new Writer(new GDLibRenderer(240, 1)))->writeString($text));
    }
}
