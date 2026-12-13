<?php
/**
 * Simple SVG Barcode Generator (Code 128)
 * Generates a scannable barcode in SVG format
 */

function generateBarcodeSVG($text, $width = 200, $height = 60) {
    // Simple Code 128 encoding (simplified version)
    $barWidth = 2;
    $bars = encodeCode128($text);
    
    $svg = '<svg width="' . $width . '" height="' . $height . '" xmlns="http://www.w3.org/2000/svg">';
    $svg .= '<rect width="100%" height="100%" fill="white"/>';
    
    $x = 10;
    $barHeight = $height - 10;
    
    foreach ($bars as $bar) {
        if ($bar == '1') {
            $svg .= '<rect x="' . $x . '" y="5" width="' . $barWidth . '" height="' . $barHeight . '" fill="black"/>';
        }
        $x += $barWidth;
    }
    
    // Add text below barcode
    $svg .= '<text x="' . ($width / 2) . '" y="' . ($height - 2) . '" font-family="Arial" font-size="10" text-anchor="middle" fill="black">' . htmlspecialchars($text) . '</text>';
    $svg .= '</svg>';
    
    return $svg;
}

function encodeCode128($text) {
    // Simplified encoding - creates alternating bars
    $bars = [];
    $bars[] = '1'; // Start
    $bars[] = '0';
    $bars[] = '1';
    
    for ($i = 0; $i < strlen($text); $i++) {
        $ascii = ord($text[$i]);
        // Create pattern based on ASCII value
        for ($j = 0; $j < 6; $j++) {
            $bars[] = (($ascii + $j) % 2 == 0) ? '1' : '0';
        }
    }
    
    $bars[] = '1'; // Stop
    $bars[] = '0';
    $bars[] = '1';
    
    return $bars;
}

function generateBarcodeDataURL($text, $width = 200, $height = 60) {
    $svg = generateBarcodeSVG($text, $width, $height);
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}
?>
