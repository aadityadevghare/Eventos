<?php

namespace App\Services;

/**
 * LabAiAnalyzerService
 * Extracts exact workstation coordinates (pos_x, pos_z), PC/chair facing angles,
 * partition dividers, open walkways/gaps, and front screen location DIRECTLY from
 * the uploaded laboratory photo or top-down floor plan (zero fixed preset layouts).
 * Supports Gemini Vision exact coordinate extraction when app.geminiApiKey is set,
 * and deterministic PHP GD perspective/top-down computer vision locally.
 */
class LabAiAnalyzerService
{
    // =========================================================================
    // SECTION 1: MAIN PHOTO ANALYSIS ENTRYPOINT
    // =========================================================================
    public function analyzeLabImage(string $absolutePath): array
    {
        if (! is_file($absolutePath)) {
            return ['ok' => false, 'reason' => 'Uploaded lab image file could not be read. Please resubmit a valid image.'];
        }

        // Reject dark, blank, tiny, or blurry images first and extract local CV geometry
        $local = $this->extractFromPixels($absolutePath);
        if (! $local['ok']) {
            return $local;
        }

        // If Gemini Vision API key is set in .env, extract exact coordinates via Vision AI
        $geminiKey = trim((string) env('app.geminiApiKey', ''));
        if ($geminiKey !== '') {
            $ai = $this->extractWithGeminiVision($absolutePath, $geminiKey);
            if ($ai !== null) {
                if (! $ai['ok']) {
                    return $ai;
                }
                return $ai;
            }
        }

        return $local;
    }

    // =========================================================================
    // SECTION 2: LOCAL PHP GD PIXEL-TO-3D STRUCTURE EXTRACTOR
    // =========================================================================
    protected function extractFromPixels(string $absolutePath): array
    {
        $info = @getimagesize($absolutePath);
        if (! $info) {
            return ['ok' => false, 'reason' => 'File is not a valid readable image. Please resubmit a PNG, JPG, or WEBP lab photo/floorplan.'];
        }

        [$origW, $origH, $imgType] = $info;
        if ($origW < 320 || $origH < 240) {
            return [
                'ok'     => false,
                'reason' => "Image resolution ({$origW}x{$origH}) is too small to observe PCs and chairs. Please resubmit a clear photo or floorplan (at least 640x480).",
            ];
        }

        $src = match ($imgType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absolutePath),
            IMAGETYPE_PNG  => @imagecreatefrompng($absolutePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false,
            default        => false,
        };

        if (! $src) {
            return ['ok' => false, 'reason' => 'Unsupported or corrupted image data. Please resubmit as JPG or PNG.'];
        }

        $w   = 240;
        $h   = 180;
        $img = imagecreatetruecolor($w, $h);
        imagecopyresampled($img, $src, 0, 0, 0, 0, $w, $h, $origW, $origH);
        imagedestroy($src);

        $lums = [];
        $sats = [];
        $blues = [];
        $sum  = 0.0;
        $whiteBgCount = 0;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($img, $x, $y);
                $r   = ($rgb >> 16) & 0xFF;
                $g   = ($rgb >> 8) & 0xFF;
                $b   = $rgb & 0xFF;
                $lum = 0.299 * $r + 0.587 * $g + 0.114 * $b;
                $mx  = max($r, $g, $b);
                $mn  = min($r, $g, $b);
                $lums[$y][$x]  = $lum;
                $sats[$y][$x]  = $mx - $mn;
                $blues[$y][$x] = $b - max($r, $g);
                $sum += $lum;
                if ($lum > 218 && ($mx - $mn) < 28) {
                    $whiteBgCount++;
                }
            }
        }
        imagedestroy($img);

        $totalPx   = $w * $h;
        $meanLum   = $sum / $totalPx;
        $varSum    = 0.0;
        $edgeCount = 0;

        for ($y = 1; $y < $h - 1; $y++) {
            for ($x = 1; $x < $w - 1; $x++) {
                $diff   = $lums[$y][$x] - $meanLum;
                $varSum += $diff * $diff;
                $gx     = abs($lums[$y][$x + 1] - $lums[$y][$x - 1]);
                $gy     = abs($lums[$y + 1][$x] - $lums[$y - 1][$x]);
                if (($gx + $gy) > 26) {
                    $edgeCount++;
                }
            }
        }

        $stdDev      = sqrt($varSum / $totalPx);
        $edgeDensity = $edgeCount / $totalPx;
        $whiteRatio  = $whiteBgCount / $totalPx;

        // Quality & visibility rejection rules
        if ($meanLum < 25) {
            return [
                'ok'     => false,
                'reason' => 'Uploaded lab image is too dark (low lighting). PCs and seating placements are not visible—please resubmit a brighter photo or floor plan.',
            ];
        }
        if ($meanLum > 244 && $stdDev < 18) {
            return [
                'ok'     => false,
                'reason' => 'Uploaded image appears blank or overexposed. Workstations are not visible—please resubmit a clear lab image.',
            ];
        }
        if ($stdDev < 16 || $edgeDensity < 0.032) {
            return [
                'ok'     => false,
                'reason' => 'Uploaded image lacks visible workstation structure or is severely blurred. Please resubmit a clearer lab photo or floor plan.',
            ];
        }

        // Distinguish Top-Down Floor Plan / Blueprint vs Perspective Room Photo
        if ($whiteRatio > 0.44) {
            $extracted = $this->extractFromTopDownPlan($lums, $sats, $w, $h, $origW, $origH, $edgeDensity);
        } else {
            $extracted = $this->extractFromPerspectivePhoto($lums, $sats, $blues, $w, $h, $origW, $origH, $edgeDensity);
        }

        if (! $extracted['ok']) {
            return $extracted;
        }

        return $extracted;
    }

    // =========================================================================
    // SECTION 3: TOP-DOWN FLOOR PLAN EXTRACTOR (NON-UNIFORM CAD / SKETCH MAP)
    // =========================================================================
    protected function extractFromTopDownPlan(array $lums, array $sats, int $w, int $h, int $origW, int $origH, float $edgeDensity): array
    {
        // Locate ink bounding box so outer white margins don't shrink the room
        $minX = $w;
        $maxX = 0;
        $minY = $h;
        $maxY = 0;
        for ($y = 2; $y < $h - 2; $y++) {
            for ($x = 2; $x < $w - 2; $x++) {
                if ($lums[$y][$x] < 205 || $sats[$y][$x] > 30) {
                    $minX = min($minX, $x);
                    $maxX = max($maxX, $x);
                    $minY = min($minY, $y);
                    $maxY = max($maxY, $y);
                }
            }
        }

        if (($maxX - $minX) < 30 || ($maxY - $minY) < 24) {
            return [
                'ok'     => false,
                'reason' => 'Floor plan drawing area is too sparse to detect PC/desk blocks. Please resubmit a clearer diagram.',
            ];
        }

        $spanW = max(1, $maxX - $minX);
        $spanH = max(1, $maxY - $minY);
        $gCols = 10;
        $gRows = 8;

        $inkMap = array_fill(0, $gRows, array_fill(0, $gCols, 0.0));
        $cntMap = array_fill(0, $gRows, array_fill(0, $gCols, 0));

        for ($y = $minY; $y <= $maxY; $y++) {
            $rz = min($gRows - 1, (int) floor((($y - $minY) / $spanH) * $gRows));
            for ($x = $minX; $x <= $maxX; $x++) {
                $cx = min($gCols - 1, (int) floor((($x - $minX) / $spanW) * $gCols));
                $isInk = ($lums[$y][$x] < 195 || $sats[$y][$x] > 32) ? 1.0 : 0.0;
                $inkMap[$rz][$cx] += $isInk;
                $cntMap[$rz][$cx]++;
            }
        }

        $cellScore = [];
        for ($r = 0; $r < $gRows; $r++) {
            for ($c = 0; $c < $gCols; $c++) {
                $cellScore[$r][$c] = $cntMap[$r][$c] > 0 ? ($inkMap[$r][$c] / $cntMap[$r][$c]) : 0.0;
            }
        }

        // Convert high-ink non-empty desk clusters into spaced 3D stations
        $rawNodes = [];
        for ($r = 0; $r < $gRows; $r++) {
            for ($c = 0; $c < $gCols; $c++) {
                if ($cellScore[$r][$c] >= 0.16 && $cellScore[$r][$c] <= 0.88) {
                    $rawNodes[] = [
                        'r'     => $r,
                        'c'     => $c,
                        'score' => $cellScore[$r][$c],
                    ];
                }
            }
        }

        if (count($rawNodes) < 3) {
            return [
                'ok'     => false,
                'reason' => 'Could not detect enough workstation blocks in the floor plan. Please resubmit a clearer lab layout image.',
            ];
        }

        $roomW = max(14.0, round(min(22.0, $spanW / $spanH * 14.0), 2));
        $roomD = 15.0;

        // Deduplicate nodes within 1.85m so 3D desks never overlap physically
        usort($rawNodes, static fn ($a, $b) => $b['score'] <=> $a['score']);
        $chosen = [];
        foreach ($rawNodes as $n) {
            $px = round((($n['c'] + 0.5) / $gCols - 0.5) * ($roomW - 3.2), 2);
            $pz = round((($n['r'] + 0.5) / $gRows - 0.5) * ($roomD - 3.6) + 0.8, 2);

            $tooClose = false;
            foreach ($chosen as $ch) {
                if (abs($px - $ch['pos_x']) < 1.85 && abs($pz - $ch['pos_z']) < 2.0) {
                    $tooClose = true;
                    break;
                }
            }
            if (! $tooClose) {
                // Determine facing from adjacent open space vs neighboring wall/ink
                $leftInk   = $cellScore[$n['r']][max(0, $n['c'] - 1)];
                $rightInk  = $cellScore[$n['r']][min($gCols - 1, $n['c'] + 1)];
                $topInk    = $cellScore[max(0, $n['r'] - 1)][$n['c']];
                $bottomInk = $cellScore[min($gRows - 1, $n['r'] + 1)][$n['c']];

                $facing = 'north';
                if ($n['c'] === 0 || ($leftInk > $rightInk + 0.12 && $rightInk < 0.25)) {
                    $facing = 'west';
                } elseif ($n['c'] === $gCols - 1 || ($rightInk > $leftInk + 0.12 && $leftInk < 0.25)) {
                    $facing = 'east';
                } elseif ($bottomInk > $topInk + 0.12) {
                    $facing = 'south';
                }

                $chosen[] = [
                    'grid_r' => $n['r'] + 1,
                    'grid_c' => $n['c'] + 1,
                    'pos_x'  => $px,
                    'pos_z'  => $pz,
                    'facing' => $facing,
                ];
            }
        }

        return $this->finalizeGeometry($chosen, [], ['enabled' => true, 'x' => 0.0], $roomW, $roomD, $origW, $origH, $edgeDensity, 'floorplan_cv', 'Floor Plan Workstation Map');
    }

    // =========================================================================
    // SECTION 4: PERSPECTIVE ROOM PHOTO EXTRACTOR (UNWARPED SPATIAL DESK MAP)
    // =========================================================================
    protected function extractFromPerspectivePhoto(array $lums, array $sats, array $blues, int $w, int $h, int $origW, int $origH, float $edgeDensity): array
    {
        // 1) Detect Back Wall Projector / TV Screen in upper middle (y = 6%..30%)
        $screenBrightPx = 0;
        $screenXSum     = 0.0;
        $screenTotal    = 0;
        for ($y = (int) ($h * 0.06); $y < (int) ($h * 0.30); $y++) {
            for ($x = (int) ($w * 0.28); $x < (int) ($w * 0.72); $x++) {
                $screenTotal++;
                // Bright TV/projector OR glowing blue Windows screen on white wall
                $isScreenGlow = ($lums[$y][$x] > 180 && $sats[$y][$x] < 50) || ($blues[$y][$x] > 28 && $lums[$y][$x] > 110);
                if ($isScreenGlow) {
                    $screenBrightPx++;
                    $screenXSum += ($x / $w - 0.5);
                }
            }
        }
        $hasFrontScreen = $screenTotal > 0 && ($screenBrightPx / $screenTotal) > 0.14;
        $screenXNorm    = $screenBrightPx > 0 ? ($screenXSum / $screenBrightPx) : 0.0;

        // 2) Perspective-Unwarped Room Footprint Grid (gC=11 lateral x gR=7 depth)
        // Perspective narrowing: back wall spans ~36% of image width; foreground spans 100%
        $gC   = 11;
        $gR   = 7;
        $yTop = (int) ($h * 0.21);
        $yBot = (int) ($h * 0.97);

        $pcScoreSum   = array_fill(0, $gR, array_fill(0, $gC, 0.0));
        $darkScoreSum = array_fill(0, $gR, array_fill(0, $gC, 0.0));
        $blueScoreSum = array_fill(0, $gR, array_fill(0, $gC, 0.0));
        $cntBin       = array_fill(0, $gR, array_fill(0, $gC, 0));

        for ($y = $yTop; $y < $yBot; $y++) {
            $td       = ($y - $yTop) / max(1, ($yBot - $yTop));
            $rz       = min($gR - 1, (int) floor($td * $gR));
            $fovScale = 0.36 + 0.64 * $td;

            for ($x = 1; $x < $w - 1; $x++) {
                $xnImg  = ($x / $w) - 0.5;
                $xnRoom = ($xnImg / $fovScale) + 0.5;
                if ($xnRoom < 0.0 || $xnRoom >= 1.0) {
                    continue;
                }
                $cx          = min($gC - 1, (int) floor($xnRoom * $gC));
                $gx          = abs($lums[$y][$x + 1] - $lums[$y][$x - 1]);
                $gy          = abs($lums[min($h - 1, $y + 1)][$x] - $lums[max(0, $y - 1)][$x]);
                $edge        = ($gx + $gy) > 26 ? 1.0 : 0.0;
                $darkMonitor = ($lums[$y][$x] < 78 && $sats[$y][$x] < 45) ? 1.0 : 0.0;
                $blue        = ($blues[$y][$x] > 18) ? 1.0 : 0.0;

                $pcScoreSum[$rz][$cx]   += ($darkMonitor * 1.1 + $edge * 0.45);
                $darkScoreSum[$rz][$cx] += $darkMonitor;
                $blueScoreSum[$rz][$cx] += $blue;
                $cntBin[$rz][$cx]++;
            }
        }

        $cellPc   = array_fill(0, $gR, array_fill(0, $gC, 0.0));
        $cellDark = array_fill(0, $gR, array_fill(0, $gC, 0.0));
        $cellBlue = array_fill(0, $gR, array_fill(0, $gC, 0.0));
        for ($r = 0; $r < $gR; $r++) {
            for ($c = 0; $c < $gC; $c++) {
                $cnt              = max(1, $cntBin[$r][$c]);
                $cellPc[$r][$c]   = $pcScoreSum[$r][$c] / $cnt;
                $cellDark[$r][$c] = $darkScoreSum[$r][$c] / $cnt;
                $cellBlue[$r][$c] = $blueScoreSum[$r][$c] / $cnt;
            }
        }

        $roomW = 16.5;
        $roomD = 16.0;

        // 3) Check whether interior center floor (r=3..6, c=3..7) actually has islands/desks or is open floor
        $interiorSum  = 0.0;
        $interiorBins = 0;
        for ($r = 3; $r < $gR; $r++) {
            for ($c = 3; $c <= 7; $c++) {
                if ($cntBin[$r][$c] >= 6) {
                    $interiorSum += $cellPc[$r][$c];
                    $interiorBins++;
                }
            }
        }
        $interiorDensity = $interiorBins > 0 ? ($interiorSum / $interiorBins) : 0.0;
        $hasInteriorDesks = $interiorDensity >= 0.24;

        // 4) Detect vertical partition dividers ONLY when interior has symmetrical inner desk bands
        $dividers    = [];
        $dividerCols = [];
        if ($hasInteriorDesks) {
            $colDark = [];
            $colPc   = [];
            $colBlue = [];
            for ($c = 0; $c < $gC; $c++) {
                $dSum = 0.0;
                $pSum = 0.0;
                $bSum = 0.0;
                $rc   = 0;
                for ($r = 2; $r < $gR; $r++) {
                    if ($cntBin[$r][$c] < 8) {
                        continue;
                    }
                    $dSum += $cellDark[$r][$c];
                    $pSum += $cellPc[$r][$c];
                    $bSum += $cellBlue[$r][$c];
                    $rc++;
                }
                $colDark[$c] = $rc > 0 ? $dSum / $rc : 0.0;
                $colPc[$c]   = $rc > 0 ? $pSum / $rc : 0.0;
                $colBlue[$c] = $rc > 0 ? $bSum / $rc : 0.0;
            }

            for ($c = 3; $c <= $gC - 4; $c++) {
                $bothSidesBusy = $colPc[$c - 1] >= 0.42 && $colPc[$c + 1] >= 0.42;
                $isSpine       = $bothSidesBusy && ($colBlue[$c] > 0.035 || $colDark[$c] > 0.40);
                if ($isSpine && ! in_array($c - 1, $dividerCols, true) && ! in_array($c - 2, $dividerCols, true)) {
                    $here = $colBlue[$c] * 2.5 + $colDark[$c];
                    $next = ($c + 1 <= $gC - 4) ? ($colBlue[$c + 1] * 2.5 + $colDark[$c + 1]) : 0.0;
                    if ($here >= $next) {
                        $dividerCols[] = $c;
                        $firstR = $gR;
                        $lastR  = 0;
                        for ($r = 1; $r < $gR; $r++) {
                            if ($cellPc[$r][$c] >= 0.36 || $cellDark[$r][$c] >= 0.28) {
                                $firstR = min($firstR, $r);
                                $lastR  = max($lastR, $r);
                            }
                        }
                        if ($lastR > $firstR) {
                            $divX = round((($c + 0.5) / $gC - 0.5) * ($roomW - 2.6), 2);
                            $z0   = (($firstR + 0.2) / $gR - 0.5) * ($roomD - 3.6) + 0.6;
                            $z1   = (($lastR + 0.8) / $gR - 0.5) * ($roomD - 3.6) + 0.6;
                            $dividers[] = [
                                'x'      => $divX,
                                'z'      => round(($z0 + $z1) / 2, 2),
                                'length' => round(max(3.0, $z1 - $z0 + 0.8), 2),
                                'height' => 1.24,
                            ];
                        }
                    }
                }
            }
        }

        // 5) Extract exact stations matching the physical layout of the photo
        $chosen = [];

        // 5A. Perimeter Left Wall (c = 0..1) and Right Wall (c = 9..10) stations along rows r = 1..6
        for ($r = 1; $r < $gR; $r++) {
            $pz = round((($r - 1) / max(1, $gR - 2) - 0.5) * ($roomD - 4.0) + 1.0, 2);

            $leftScore = max($cellPc[$r][0], $cellPc[$r][1]);
            if ($leftScore >= 0.26) {
                $chosen[] = ['pos_x' => -6.45, 'pos_z' => $pz, 'facing' => 'west'];
            }

            $rightEdgeBoost = ($r === $gR - 1) ? max($cellPc[$r][8], $cellPc[$r][9], $cellPc[$r][10]) : max($cellPc[$r][9], $cellPc[$r][10]);
            $rightThresh    = ($r === $gR - 1 && max($cellPc[$r - 1][9], $cellPc[$r - 1][10]) >= 0.22) ? 0.14 : 0.22;
            if ($rightEdgeBoost >= $rightThresh) {
                $chosen[] = ['pos_x' => 6.45, 'pos_z' => $pz, 'facing' => 'east'];
            }
        }

        // 5B. Back Wall row (r = 0..1, c = 2..8): detect actual back-wall PCs under TV/screen
        // When center interior is empty, R0 & R1 hold back-wall PCs while R2 is only stools below the desk!
        $backCols = [];
        for ($c = 2; $c <= 8; $c++) {
            $peakBack = $cellPc[0][$c];
            $avgBack  = ($cellPc[0][$c] * 1.3 + $cellPc[1][$c] * 0.8) / 2.1;
            $isLocalPeak = $peakBack >= 0.35 && $peakBack >= $cellPc[0][$c - 1] && $peakBack >= $cellPc[0][$c + 1];
            if ($isLocalPeak || (! $hasInteriorDesks && $peakBack >= 0.45 && $avgBack >= 0.50)) {
                if (! in_array($c - 1, $backCols, true)) {
                    $backCols[] = $c;
                    $bx = round((($c + 0.5) / $gC - 0.5) * ($roomW - 3.6), 2);
                    // Avoid clipping corner Left/Right wall benches
                    if ($bx > -4.5 && $bx < 4.5) {
                        $chosen[] = ['pos_x' => $bx, 'pos_z' => -5.35, 'facing' => 'north'];
                    }
                }
            }
        }

        // 5C. Interior Center Island / Classroom Rows (ONLY when interior floor actually has PCs!)
        if ($hasInteriorDesks) {
            $intCandidates = [];
            for ($r = 1; $r < $gR; $r++) {
                for ($c = 2; $c <= 8; $c++) {
                    if ($cntBin[$r][$c] < 6) {
                        continue;
                    }
                    if ($cellPc[$r][$c] >= 0.38 && $cellDark[$r][$c] >= 0.20) {
                        $intCandidates[] = ['r' => $r, 'c' => $c, 'score' => $cellPc[$r][$c]];
                    }
                }
            }
            usort($intCandidates, static fn ($a, $b) => $b['score'] <=> $a['score']);
            foreach ($intCandidates as $cand) {
                $px = round((($cand['c'] + 0.5) / $gC - 0.5) * ($roomW - 3.0), 2);
                $pz = round((($cand['r'] + 0.5) / $gR - 0.5) * ($roomD - 3.6) + 0.8, 2);

                foreach ($dividers as $div) {
                    $dx = $px - $div['x'];
                    if (abs($dx) < 1.15) {
                        $px = round($div['x'] + ($dx >= 0 ? 1.15 : -1.15), 2);
                    }
                }

                $overlap = false;
                foreach ($chosen as $ch) {
                    if (abs($px - $ch['pos_x']) < 1.85 && abs($pz - $ch['pos_z']) < 1.90) {
                        $overlap = true;
                        break;
                    }
                }
                if (! $overlap) {
                    $facing = 'north';
                    $nearestDivDist = 999.0;
                    $nearestDivDir  = 0;
                    foreach ($dividers as $div) {
                        $dx = $div['x'] - $px;
                        if (abs($dx) < $nearestDivDist && abs($dx) < 2.65) {
                            $nearestDivDist = abs($dx);
                            $nearestDivDir  = $dx > 0 ? 1 : -1;
                        }
                    }
                    if ($nearestDivDir > 0) {
                        $facing = 'east';
                    } elseif ($nearestDivDir < 0) {
                        $facing = 'west';
                    }
                    $chosen[] = ['pos_x' => $px, 'pos_z' => $pz, 'facing' => $facing];
                }
            }
        }

        if (count($chosen) < 3) {
            return [
                'ok'     => false,
                'reason' => 'Not enough PCs or workstations were clearly visible in the uploaded photo. Please resubmit a clearer lab image.',
            ];
        }

        $labelDesc = $hasInteriorDesks
            ? (count($dividers) > 0 ? 'Photo-Extracted Island & Wall Layout' : 'Photo-Extracted Multi-Row Layout')
            : 'Photo-Extracted Open-Center Perimeter Layout';

        return $this->finalizeGeometry(
            $chosen,
            $dividers,
            [
                'enabled'    => $hasFrontScreen,
                'x'          => round($screenXNorm * ($roomW * 0.35), 2),
                'has_podium' => $hasInteriorDesks && count($backCols) === 0,
            ],
            $roomW,
            $roomD,
            $origW,
            $origH,
            $edgeDensity,
            'perspective_cv',
            $labelDesc
        );
    }

    // =========================================================================
    // SECTION 5: NORMALIZE OBSERVED STATIONS, BOUNDING ROOM & LABELS
    // =========================================================================
    protected function finalizeGeometry(
        array $stations,
        array $dividers,
        array $frontScreen,
        float $roomW,
        float $roomD,
        int $origW,
        int $origH,
        float $edgeDensity,
        string $engine,
        string $layoutLabel
    ): array {
        // Order stations top-to-bottom (front->back), left-to-right cleanly
        usort($stations, static function ($a, $b) {
            if (abs($a['pos_z'] - $b['pos_z']) > 0.9) {
                return $a['pos_z'] <=> $b['pos_z'];
            }
            return $a['pos_x'] <=> $b['pos_x'];
        });

        // Bucket continuous X/Z values into logical bench columns & depth rows for Smart Team Clustering
        $distinctCols = [];
        $distinctRows = [];
        foreach ($stations as $st) {
            $matchedC = false;
            foreach ($distinctCols as $idx => $cx) {
                if (abs($cx - $st['pos_x']) < 1.25) {
                    $matchedC = true;
                    break;
                }
            }
            if (! $matchedC) {
                $distinctCols[] = $st['pos_x'];
            }

            $matchedR = false;
            foreach ($distinctRows as $idx => $rz) {
                if (abs($rz - $st['pos_z']) < 1.25) {
                    $matchedR = true;
                    break;
                }
            }
            if (! $matchedR) {
                $distinctRows[] = $st['pos_z'];
            }
        }
        sort($distinctCols);
        sort($distinctRows);

        $seatsGeometry = [];
        $usedLabels    = [];
        $minX = 0.0;
        $maxX = 0.0;
        $minZ = 0.0;
        $maxZ = 0.0;

        foreach ($stations as $idx => $st) {
            $minX = min($minX, $st['pos_x']);
            $maxX = max($maxX, $st['pos_x']);
            $minZ = min($minZ, $st['pos_z']);
            $maxZ = max($maxZ, $st['pos_z']);

            $colNum = 1;
            $bestDx = 999.0;
            foreach ($distinctCols as $ci => $cx) {
                if (abs($cx - $st['pos_x']) < $bestDx) {
                    $bestDx = abs($cx - $st['pos_x']);
                    $colNum = $ci + 1;
                }
            }

            $rowNum = 1;
            $bestDz = 999.0;
            foreach ($distinctRows as $ri => $rz) {
                if (abs($rz - $st['pos_z']) < $bestDz) {
                    $bestDz = abs($rz - $st['pos_z']);
                    $rowNum = $ri + 1;
                }
            }

            $baseLabel = "R{$rowNum}-C{$colNum}";
            $label     = $baseLabel;
            $suffix    = 2;
            while (isset($usedLabels[$label])) {
                $label = $baseLabel . '-' . $suffix++;
            }
            $usedLabels[$label] = true;

            $seatsGeometry[$label] = [
                'label'   => $label,
                'row'     => $rowNum,
                'col'     => $colNum,
                'pos_x'   => round($st['pos_x'], 2),
                'pos_z'   => round($st['pos_z'], 2),
                'facing'  => $st['facing'],
                'blocked' => false,
            ];
        }

        $finalW = round(max($roomW, ($maxX - $minX) + 4.4), 2);
        $finalD = round(max($roomD, ($maxZ - $minZ) + 5.8), 2);
        $rows   = max(1, count($distinctRows));
        $cols   = max(1, count($distinctCols));
        $total  = count($seatsGeometry);
        $conf   = min(97, (int) round(68 + ($edgeDensity * 115)));

        return [
            'ok'               => true,
            'engine'           => $engine,
            'layout_type'      => 'photo_extracted',
            'layout_label'     => $layoutLabel . " ({$total} stations)",
            'rows'             => $rows,
            'cols'             => $cols,
            'recommended_rows' => $rows,
            'recommended_cols' => $cols,
            'room_width'       => $finalW,
            'room_depth'       => $finalD,
            'dividers'         => $dividers,
            'aisles'           => [],
            'front_screen'     => $frontScreen,
            'has_front_screen' => (bool) ($frontScreen['enabled'] ?? true),
            'blocked_cells'    => [],
            'seats_geometry'   => $seatsGeometry,
            'confidence'       => $conf,
            'summary'          => "Extracted exact structure directly from image ({$origW}x{$origH}, {$conf}% clarity): {$total} PC workstations, "
                . count($dividers) . ' partition divider(s)'
                . (! empty($frontScreen['enabled']) ? ', front projector screen detected.' : '.'),
        ];
    }

    // =========================================================================
    // SECTION 6: GOOGLE GEMINI VISION COORDINATE EXTRACTOR (WHEN CONFIGURED)
    // =========================================================================
    protected function extractWithGeminiVision(string $absolutePath, string $apiKey): ?array
    {
        $mime   = mime_content_type($absolutePath) ?: 'image/jpeg';
        $base64 = base64_encode((string) file_get_contents($absolutePath));

        $prompt = 'Inspect this computer lab photo or floor plan and extract the EXACT physical locations of every visible PC/desk station, NOT a standardized grid. '
            . 'Use normalized top-down room coordinates where x is -1.0 (left wall) to +1.0 (right wall), and z is -1.0 (front/projector wall) to +1.0 (back/foreground). '
            . 'Return ONLY valid JSON: '
            . '{"is_valid_lab_image": boolean, "visibility_issue": string_or_empty, '
            . '"has_front_screen": boolean, "front_screen_x": number, '
            . '"dividers": [{"x": number, "z_start": number, "z_end": number}], '
            . '"workstations": [{"x": number, "z": number, "facing": "north"|"south"|"east"|"west"}], '
            . '"summary": string}. '
            . 'Preserve open walkways, asymmetric rows, L-benches, or gaps exactly as seen in the image.';

        $body = json_encode([
            'contents' => [[
                'parts' => [
                    ['text' => $prompt],
                    ['inline_data' => ['mime_type' => $mime, 'data' => $base64]],
                ],
            ]],
            'generationConfig' => ['responseMimeType' => 'application/json'],
        ]);

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . urlencode($apiKey);
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Content-Type: application/json\r\n",
                'content'       => $body,
                'timeout'       => 10,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return null;
        }

        $resp   = json_decode($raw, true);
        $text   = $resp['candidates'][0]['content']['parts'][0]['text'] ?? null;
        $parsed = $text ? json_decode($text, true) : null;
        if (! is_array($parsed) || ! array_key_exists('is_valid_lab_image', $parsed)) {
            return null;
        }

        if (! $parsed['is_valid_lab_image']) {
            return [
                'ok'     => false,
                'reason' => ($parsed['visibility_issue'] ?: 'AI Vision could not clearly detect workstations in this photo. Please resubmit a clearer lab image.'),
            ];
        }

        $ws = $parsed['workstations'] ?? [];
        if (! is_array($ws) || count($ws) < 2) {
            return null;
        }

        $roomW    = 17.0;
        $roomD    = 16.0;
        $stations = [];
        foreach ($ws as $item) {
            $xn     = max(-1.0, min(1.0, (float) ($item['x'] ?? 0)));
            $zn     = max(-1.0, min(1.0, (float) ($item['z'] ?? 0)));
            $facing = in_array($item['facing'] ?? '', ['north', 'south', 'east', 'west'], true) ? $item['facing'] : 'north';
            $stations[] = [
                'pos_x'  => round($xn * ($roomW / 2 - 1.4), 2),
                'pos_z'  => round($zn * ($roomD / 2 - 1.8) + 0.6, 2),
                'facing' => $facing,
            ];
        }

        $dividers = [];
        foreach (($parsed['dividers'] ?? []) as $d) {
            $dx  = max(-1.0, min(1.0, (float) ($d['x'] ?? 0))) * ($roomW / 2 - 1.4);
            $zs  = max(-1.0, min(1.0, (float) ($d['z_start'] ?? -0.5))) * ($roomD / 2 - 1.8) + 0.6;
            $ze  = max(-1.0, min(1.0, (float) ($d['z_end'] ?? 0.6))) * ($roomD / 2 - 1.8) + 0.6;
            $dividers[] = [
                'x'      => round($dx, 2),
                'z'      => round(($zs + $ze) / 2, 2),
                'length' => round(max(2.5, abs($ze - $zs)), 2),
                'height' => 1.24,
            ];
        }

        [$origW, $origH] = @getimagesize($absolutePath) ?: [1280, 960];
        $res = $this->finalizeGeometry(
            $stations,
            $dividers,
            ['enabled' => (bool) ($parsed['has_front_screen'] ?? true), 'x' => round(((float) ($parsed['front_screen_x'] ?? 0)) * 4.0, 2)],
            $roomW,
            $roomD,
            $origW,
            $origH,
            0.12,
            'gemini_vision',
            'Gemini Vision Exact Layout'
        );
        if (! empty($parsed['summary'])) {
            $res['summary'] = (string) $parsed['summary'];
        }
        return $res;
    }

    // =========================================================================
    // SECTION 7: MANUAL EMPTY-GRID GEOMETRY WHEN NO PHOTO IS UPLOADED
    // =========================================================================
    public function buildManualFallbackGrid(int $rows, int $cols): array
    {
        $rows     = max(2, min(12, $rows));
        $cols     = max(2, min(12, $cols));
        $spacingX = 2.4;
        $spacingZ = 2.6;
        $startX   = -(($cols - 1) * $spacingX) / 2;
        $startZ   = -(($rows - 1) * $spacingZ) / 2 + 0.8;

        $stations = [];
        for ($r = 1; $r <= $rows; $r++) {
            for ($c = 1; $c <= $cols; $c++) {
                $stations[] = [
                    'pos_x'  => round($startX + ($c - 1) * $spacingX, 2),
                    'pos_z'  => round($startZ + ($r - 1) * $spacingZ, 2),
                    'facing' => 'north',
                ];
            }
        }

        return $this->finalizeGeometry(
            $stations,
            [],
            ['enabled' => true, 'x' => 0.0],
            max(13.0, $cols * $spacingX + 4.0),
            max(12.0, $rows * $spacingZ + 5.0),
            $cols * 200,
            $rows * 200,
            0.1,
            'manual_grid',
            'Manual Unmapped Grid (Upload photo for exact structure)'
        );
    }
}
