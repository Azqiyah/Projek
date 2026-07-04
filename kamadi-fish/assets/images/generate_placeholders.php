<?php
/**
 * Script untuk generate placeholder images
 * Jalankan sekali: php generate_placeholders.php
 */

// QR Code placeholder
$qrSize = 300;
$qr = imagecreatetruecolor($qrSize, $qrSize);
$white = imagecolorallocate($qr, 255, 255, 255);
$black = imagecolorallocate($qr, 0, 0, 0);
$green = imagecolorallocate($qr, 45, 106, 79);
$blue  = imagecolorallocate($qr, 30, 96, 145);

imagefill($qr, 0, 0, $white);

// Border
imagerectangle($qr, 10, 10, $qrSize-10, $qrSize-10, $black);
imagerectangle($qr, 11, 11, $qrSize-11, $qrSize-11, $black);

// QR pattern simulation
$cellSize = 8;
$pattern = [
    [1,1,1,1,1,1,1,0,1,0,1,0,1,0,1,1,1,1,1,1,1],
    [1,0,0,0,0,0,1,0,0,1,0,1,0,0,1,0,0,0,0,0,1],
    [1,0,1,1,1,0,1,0,1,0,1,0,1,0,1,0,1,1,1,0,1],
    [1,0,1,1,1,0,1,0,0,1,0,1,0,0,1,0,1,1,1,0,1],
    [1,0,1,1,1,0,1,0,1,0,1,0,1,0,1,0,1,1,1,0,1],
    [1,0,0,0,0,0,1,0,0,1,0,1,0,0,1,0,0,0,0,0,1],
    [1,1,1,1,1,1,1,0,1,0,1,0,1,0,1,1,1,1,1,1,1],
    [0,0,0,0,0,0,0,0,1,1,0,1,0,0,0,0,0,0,0,0,0],
    [1,0,1,1,0,1,1,1,0,0,1,0,1,1,1,0,1,1,0,1,1],
    [0,1,0,0,1,0,0,0,1,0,0,1,0,0,0,1,0,0,1,0,0],
    [1,0,1,0,1,0,1,0,0,1,0,0,1,0,1,0,1,0,1,0,1],
    [0,1,0,1,0,1,0,1,0,0,1,0,0,1,0,1,0,1,0,1,0],
    [1,0,1,0,1,0,1,0,1,0,0,1,0,0,1,0,1,0,1,0,1],
    [0,0,0,0,0,0,0,0,1,1,0,0,1,0,0,0,0,0,0,0,0],
    [1,1,1,1,1,1,1,0,0,0,1,0,1,0,1,1,1,1,1,1,1],
    [1,0,0,0,0,0,1,0,1,0,0,1,0,0,1,0,0,0,0,0,1],
    [1,0,1,1,1,0,1,0,0,1,0,0,1,0,1,0,1,1,1,0,1],
    [1,0,1,1,1,0,1,0,1,0,1,0,0,1,1,0,1,1,1,0,1],
    [1,0,1,1,1,0,1,0,0,1,0,1,0,0,1,0,1,1,1,0,1],
    [1,0,0,0,0,0,1,0,1,0,1,0,1,0,1,0,0,0,0,0,1],
    [1,1,1,1,1,1,1,0,0,1,0,1,0,0,1,1,1,1,1,1,1],
];

$startX = ($qrSize - count($pattern[0]) * $cellSize) / 2;
$startY = ($qrSize - count($pattern) * $cellSize) / 2;

foreach ($pattern as $row => $cols) {
    foreach ($cols as $col => $val) {
        if ($val) {
            imagefilledrectangle(
                $qr,
                (int)($startX + $col * $cellSize),
                (int)($startY + $row * $cellSize),
                (int)($startX + ($col + 1) * $cellSize - 1),
                (int)($startY + ($row + 1) * $cellSize - 1),
                $black
            );
        }
    }
}

// Text
$font = 5;
$text = 'PT Kamadi Fish Farm';
$textWidth = imagefontwidth($font) * strlen($text);
imagestring($qr, $font, ($qrSize - $textWidth) / 2, $qrSize - 25, $text, $green);

imagepng($qr, __DIR__ . '/qr-payment.png');
imagedestroy($qr);

// No-image placeholder
$noImg = imagecreatetruecolor(400, 300);
$bgColor = imagecolorallocate($noImg, 248, 249, 250);
$textColor = imagecolorallocate($noImg, 173, 181, 189);
$borderColor = imagecolorallocate($noImg, 222, 226, 230);

imagefill($noImg, 0, 0, $bgColor);
imagerectangle($noImg, 0, 0, 399, 299, $borderColor);

$noImgText = 'Tidak Ada Gambar';
$tw = imagefontwidth(4) * strlen($noImgText);
imagestring($noImg, 4, (400 - $tw) / 2, 130, $noImgText, $textColor);

imagepng($noImg, __DIR__ . '/no-image.png');
imagedestroy($noImg);

echo "Placeholder images generated successfully!\n";
echo "- qr-payment.png\n";
echo "- no-image.png\n";
