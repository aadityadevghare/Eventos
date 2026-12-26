<?php

namespace App\Services;

/**
 * Generates custom, prompt-tailored vector event posters, banners, emblems,
 * and optional raster AI concept art that always render reliably in chat
 * and download cleanly as PNG or SVG.
 */
class EventDesignService
{
    public function __construct(private bool $enableExternalFallback = true)
    {
    }

    /**
     * @return list<array{title: string, subtitle: string, url: string, format: string}>
     */
    public function generateEventDesignConcepts(string $prompt, ?string $externalImageUrl = null): array
    {
        $spec     = $this->parseDesignSpec($prompt);
        $concepts = [];
        $lower    = mb_strtolower($prompt);

        if ($externalImageUrl !== null && $externalImageUrl !== '') {
            $concepts[] = [
                'title'    => 'AI Studio · ' . $spec['title'],
                'subtitle' => 'External AI Rendered Artwork',
                'url'      => $externalImageUrl,
                'format'   => 'png',
            ];
        } else {
            $aiImg = $this->tryPollinationsImage($spec['ai_prompt'], $spec['seed']);
            if ($aiImg !== null) {
                $concepts[] = [
                    'title'    => 'AI Concept · ' . $spec['title'],
                    'subtitle' => 'AI Rendered Artwork',
                    'url'      => $aiImg,
                    'format'   => 'jpg',
                ];
            }
        }

        $wantsPoster = (bool) preg_match('/\b(poster|banner|flyer|cover|stage|header|thumbnail)\b/i', $lower);

        $banner = [
            'title'    => $spec['title'] . ' — Event Poster',
            'subtitle' => 'Widescreen Stage Banner',
            'url'      => $this->buildVectorBannerSvg($spec),
            'format'   => 'svg',
        ];
        $crest = [
            'title'    => $spec['title'] . ' — Emblem Crest',
            'subtitle' => $spec['category'] . ' Badge',
            'url'      => $this->buildVectorLogoSvg($spec, 'crest'),
            'format'   => 'svg',
        ];
        $monogram = [
            'title'    => $spec['title'] . ' — Modern Mark',
            'subtitle' => 'Minimal Monogram Logo',
            'url'      => $this->buildVectorLogoSvg($spec, 'monogram'),
            'format'   => 'svg',
        ];

        $concepts = array_merge(
            $concepts,
            $wantsPoster ? [$banner, $crest, $monogram] : [$crest, $banner, $monogram]
        );

        return array_slice($concepts, 0, 3);
    }

    private function tryPollinationsImage(string $aiPrompt, int $seed): ?string
    {
        if (! $this->enableExternalFallback || ! function_exists('curl_init')) {
            return null;
        }
        $url = 'https://image.pollinations.ai/prompt/' . rawurlencode($aiPrompt)
            . '?width=768&height=512&nologo=true&seed=' . $seed;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_HTTPHEADER     => ['Accept: image/jpeg,image/png,*/*'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $mime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($code === 200 && is_string($raw) && strlen($raw) > 4096 && str_starts_with(strtolower($mime), 'image/')) {
            $cleanMime = explode(';', $mime)[0];
            return 'data:' . trim($cleanMime) . ';base64,' . base64_encode($raw);
        }
        return null;
    }

    private function parseDesignSpec(string $prompt): array
    {
        $lower = mb_strtolower($prompt);

        $title = '';
        if (preg_match('/["\']([^"\']{2,40})["\']/', $prompt, $qm)) {
            $title = trim($qm[1]);
        } else {
            $cleaned = preg_replace(
                '/\b(please|can you|could you|generate|create|make|draw|design|render|new|another|more|variations?|concepts?|the|a|an|image|img|photo|picture|poster|banner|logo|emblem|badge|flyer|art|of|for|me|my|our|next|upcoming|event|evenyt|evnt|fest|competition|in|with|style|colors?|theme|and|blue|cyan|red|crimson|green|emerald|gold|yellow|purple|violet|orange|dark|light|black|white)\b/iu',
                ' ',
                $prompt
            );
            $cleaned = preg_replace('/[^A-Za-z0-9\s&+\-]/u', ' ', (string) $cleaned);
            $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned));
            if ($cleaned !== '') {
                $words = array_slice(explode(' ', $cleaned), 0, 4);
                $title = implode(' ', $words);
            }
        }
        if ($title === '') {
            $title = 'CODING ARENA';
        }
        $title = mb_strtoupper(mb_strimwidth($title, 0, 22, ''));

        $parts    = preg_split('/\s+/', trim($title)) ?: [$title];
        $initials = count($parts) >= 2
            ? strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1) . (isset($parts[2]) ? substr($parts[2], 0, 1) : ''))
            : strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $title) ?: 'OP', 0, 2));

        $icon     = 'spark';
        $category = 'INNOVATION & TECH';
        if (preg_match('/(hack|code|coding|dev|software|program|tech|cyber|data)/i', $lower)) {
            $icon     = 'circuit';
            $category = 'TECH & CODING ARENA';
        } elseif (preg_match('/(robot|mech|hardware|drone|iot|auto)/i', $lower)) {
            $icon     = 'gear';
            $category = 'ROBOTICS & ENGINEERING';
        } elseif (preg_match('/(esport|game|gaming|lan|valorant|arena)/i', $lower)) {
            $icon     = 'shield';
            $category = 'ESPORTS TOURNAMENT';
        } elseif (preg_match('/(ai|ml|neural|quantum|brain)/i', $lower)) {
            $icon     = 'neural';
            $category = 'AI & FUTURE TECH';
        } elseif (preg_match('/(startup|pitch|business|summit|mun|quiz|symposium)/i', $lower)) {
            $icon     = 'crown';
            $category = 'SUMMIT & CHALLENGE';
        }

        $palettes = [
            ['bg1' => '#090D1A', 'bg2' => '#111B36', 'p1' => '#00E5FF', 'p2' => '#6366F1', 'txt' => '#F8FAFC', 'name' => 'cyber'],
            ['bg1' => '#120914', 'bg2' => '#26102B', 'p1' => '#F43F5E', 'p2' => '#FB923C', 'txt' => '#FFF7ED', 'name' => 'solar'],
            ['bg1' => '#081412', 'bg2' => '#0F2924', 'p1' => '#10B981', 'p2' => '#38BDF8', 'txt' => '#ECFDF5', 'name' => 'emerald'],
            ['bg1' => '#110E08', 'bg2' => '#241C0C', 'p1' => '#F59E0B', 'p2' => '#EF4444', 'txt' => '#FFFBEB', 'name' => 'gold'],
            ['bg1' => '#0F0B1A', 'bg2' => '#21143B', 'p1' => '#A855F7', 'p2' => '#EC4899', 'txt' => '#FAF5FF', 'name' => 'violet'],
            ['bg1' => '#0B0B10', 'bg2' => '#1A1116', 'p1' => '#D9222A', 'p2' => '#F59E0B', 'txt' => '#F2F2ED', 'name' => 'crimson'],
        ];

        $palIdx = abs(crc32($prompt . microtime(false))) % count($palettes);
        if (str_contains($lower, 'blue') || str_contains($lower, 'cyan')) {
            $palIdx = 0;
        } elseif (str_contains($lower, 'orange') || str_contains($lower, 'sunset')) {
            $palIdx = 1;
        } elseif (str_contains($lower, 'green') || str_contains($lower, 'emerald')) {
            $palIdx = 2;
        } elseif (str_contains($lower, 'gold') || str_contains($lower, 'yellow')) {
            $palIdx = 3;
        } elseif (str_contains($lower, 'purple') || str_contains($lower, 'violet')) {
            $palIdx = 4;
        } elseif (str_contains($lower, 'red') || str_contains($lower, 'crimson')) {
            $palIdx = 5;
        }

        $palette = $palettes[$palIdx];
        $seed    = random_int(100, 999999);

        return [
            'title'     => $title,
            'initials'  => $initials,
            'category'  => $category,
            'icon'      => $icon,
            'palette'   => $palette,
            'seed'      => $seed,
            'ai_prompt' => "modern vector poster artwork for {$title} college event, {$category}, clean geometric design, {$palette['name']} colors, dark background, sharp graphic design",
        ];
    }

    private function buildIconMarkup(string $icon, string $c1, string $c2): string
    {
        return match ($icon) {
            'circuit' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6" stroke-linecap="round" stroke-linejoin="round">'
                . '<polyline points="355,250 315,295 355,340"/>'
                . '<polyline points="445,250 485,295 445,340"/>'
                . '<line x1="415" y1="235" x2="385" y2="355" stroke="' . $c2 . '"/>'
                . '<circle cx="315" cy="295" r="7" fill="' . $c1 . '"/>'
                . '<circle cx="485" cy="295" r="7" fill="' . $c1 . '"/>'
                . '</g>',
            'gear' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6">'
                . '<circle cx="400" cy="295" r="46"/>'
                . '<circle cx="400" cy="295" r="18" stroke="' . $c2 . '"/>'
                . '<line x1="400" y1="232" x2="400" y2="250"/><line x1="400" y1="340" x2="400" y2="358"/>'
                . '<line x1="337" y1="295" x2="355" y2="295"/><line x1="445" y1="295" x2="463" y2="295"/>'
                . '<line x1="355" y1="250" x2="368" y2="263"/><line x1="432" y1="327" x2="445" y2="340"/>'
                . '<line x1="445" y1="250" x2="432" y2="263"/><line x1="368" y1="327" x2="355" y2="340"/>'
                . '</g>',
            'shield' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6" stroke-linejoin="round">'
                . '<path d="M400 228 L462 252 V302 C462 340 434 366 400 378 C366 366 338 340 338 302 V252 Z"/>'
                . '<polygon points="400,262 412,290 442,290 418,308 426,336 400,320 374,336 382,308 358,290 388,290" fill="' . $c2 . '" stroke="none"/>'
                . '</g>',
            'neural' => '<g stroke="' . $c1 . '" stroke-width="3.5" fill="' . $c2 . '">'
                . '<line x1="340" y1="265" x2="400" y2="245"/><line x1="340" y1="265" x2="400" y2="295"/><line x1="340" y1="325" x2="400" y2="295"/>'
                . '<line x1="340" y1="325" x2="400" y2="345"/><line x1="400" y1="245" x2="460" y2="295"/><line x1="400" y1="295" x2="460" y2="295"/>'
                . '<line x1="400" y1="345" x2="460" y2="295"/>'
                . '<circle cx="340" cy="265" r="9"/><circle cx="340" cy="325" r="9"/>'
                . '<circle cx="400" cy="245" r="9"/><circle cx="400" cy="295" r="11" fill="' . $c1 . '"/><circle cx="400" cy="345" r="9"/>'
                . '<circle cx="460" cy="295" r="10"/>'
                . '</g>',
            'crown' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6" stroke-linejoin="round">'
                . '<path d="M335 335 L350 262 L382 295 L400 245 L418 295 L450 262 L465 335 Z"/>'
                . '<line x1="335" y1="352" x2="465" y2="352" stroke="' . $c2 . '"/>'
                . '</g>',
            default => '<g fill="none" stroke="' . $c1 . '" stroke-width="5.5" stroke-linejoin="round">'
                . '<polygon points="400,232 454,264 454,328 400,360 346,328 346,264"/>'
                . '<polygon points="400,258 430,296 400,334 370,296" fill="' . $c2 . '" stroke="none"/>'
                . '</g>',
        };
    }

    private function buildVectorLogoSvg(array $spec, string $variant): string
    {
        $p        = $spec['palette'];
        $title    = htmlspecialchars($spec['title'], ENT_QUOTES, 'UTF-8');
        $initials = htmlspecialchars($spec['initials'], ENT_QUOTES, 'UTF-8');
        $cat      = htmlspecialchars($spec['category'], ENT_QUOTES, 'UTF-8');
        $iconSvg  = $this->buildIconMarkup($spec['icon'], $p['p1'], $p['p2']);
        $fontSize = mb_strlen($spec['title']) > 12 ? 48 : 62;

        if ($variant === 'monogram') {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" width="900" height="900">'
                . '<defs>'
                . '<linearGradient id="bgM" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['bg2'] . '"/><stop offset="100%" stop-color="' . $p['bg1'] . '"/></linearGradient>'
                . '<linearGradient id="accM" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['p1'] . '"/><stop offset="100%" stop-color="' . $p['p2'] . '"/></linearGradient>'
                . '</defs>'
                . '<rect width="800" height="800" rx="48" fill="url(#bgM)"/>'
                . '<circle cx="400" cy="310" r="220" fill="' . $p['p1'] . '" opacity="0.10"/>'
                . '<circle cx="400" cy="310" r="158" fill="none" stroke="url(#accM)" stroke-width="5" stroke-dasharray="18 10"/>'
                . '<rect x="275" y="185" width="250" height="250" rx="56" transform="rotate(45 400 310)" fill="' . $p['bg1'] . '" stroke="url(#accM)" stroke-width="6"/>'
                . '<text x="400" y="342" text-anchor="middle" font-family="Arial Black, Impact, sans-serif" font-weight="900" font-size="112" fill="' . $p['txt'] . '" letter-spacing="4">' . $initials . '</text>'
                . '<line x1="210" y1="535" x2="590" y2="535" stroke="url(#accM)" stroke-width="3" opacity="0.7"/>'
                . '<text x="400" y="608" text-anchor="middle" font-family="Arial Black, sans-serif" font-weight="900" font-size="' . $fontSize . '" fill="' . $p['txt'] . '" letter-spacing="6">' . $title . '</text>'
                . '<text x="400" y="656" text-anchor="middle" font-family="monospace" font-weight="700" font-size="20" fill="' . $p['p1'] . '" letter-spacing="6">' . $cat . '</text>'
                . '</svg>';
            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" width="900" height="900">'
            . '<defs>'
            . '<radialGradient id="glowC" cx="50%" cy="38%" r="55%"><stop offset="0%" stop-color="' . $p['p1'] . '" stop-opacity="0.32"/><stop offset="100%" stop-color="' . $p['bg1'] . '" stop-opacity="0"/></radialGradient>'
            . '<linearGradient id="accC" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['p1'] . '"/><stop offset="100%" stop-color="' . $p['p2'] . '"/></linearGradient>'
            . '</defs>'
            . '<rect width="800" height="800" rx="48" fill="' . $p['bg1'] . '"/>'
            . '<rect width="800" height="800" rx="48" fill="url(#glowC)"/>'
            . '<g stroke="' . $p['txt'] . '" stroke-opacity="0.06" stroke-width="1">'
            . '<line x1="160" y1="0" x2="160" y2="800"/><line x1="320" y1="0" x2="320" y2="800"/><line x1="480" y1="0" x2="480" y2="800"/><line x1="640" y1="0" x2="640" y2="800"/>'
            . '<line x1="0" y1="160" x2="800" y2="160"/><line x1="0" y1="320" x2="800" y2="320"/><line x1="0" y1="480" x2="800" y2="480"/><line x1="0" y1="640" x2="800" y2="640"/>'
            . '</g>'
            . '<polygon points="400,115 562,208 562,394 400,487 238,394 238,208" fill="' . $p['bg2'] . '" stroke="url(#accC)" stroke-width="7"/>'
            . '<polygon points="400,145 536,223 536,379 400,457 264,379 264,223" fill="none" stroke="' . $p['txt'] . '" stroke-opacity="0.22" stroke-width="2"/>'
            . $iconSvg
            . '<rect x="190" y="535" width="420" height="4" rx="2" fill="url(#accC)"/>'
            . '<text x="400" y="612" text-anchor="middle" font-family="Arial Black, Impact, sans-serif" font-weight="900" font-size="' . $fontSize . '" fill="' . $p['txt'] . '" letter-spacing="5">' . $title . '</text>'
            . '<text x="400" y="660" text-anchor="middle" font-family="monospace" font-weight="700" font-size="20" fill="' . $p['p1'] . '" letter-spacing="5">' . $cat . '</text>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function buildVectorBannerSvg(array $spec): string
    {
        $p        = $spec['palette'];
        $title    = htmlspecialchars($spec['title'], ENT_QUOTES, 'UTF-8');
        $cat      = htmlspecialchars($spec['category'], ENT_QUOTES, 'UTF-8');
        $fontSize = mb_strlen($spec['title']) > 13 ? 72 : 94;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 675" width="1200" height="675">'
            . '<defs>'
            . '<linearGradient id="bgB" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['bg1'] . '"/><stop offset="100%" stop-color="' . $p['bg2'] . '"/></linearGradient>'
            . '<linearGradient id="accB" x1="0" y1="0" x2="1" y2="0"><stop offset="0%" stop-color="' . $p['p1'] . '"/><stop offset="100%" stop-color="' . $p['p2'] . '"/></linearGradient>'
            . '</defs>'
            . '<rect width="1200" height="675" fill="url(#bgB)"/>'
            . '<polygon points="0,0 520,0 320,675 0,675" fill="' . $p['p1'] . '" opacity="0.14"/>'
            . '<polygon points="920,0 1200,0 1200,675 740,675" fill="' . $p['p2'] . '" opacity="0.16"/>'
            . '<circle cx="960" cy="338" r="240" fill="none" stroke="' . $p['p1'] . '" stroke-opacity="0.32" stroke-width="3"/>'
            . '<circle cx="960" cy="338" r="170" fill="none" stroke="' . $p['p2'] . '" stroke-opacity="0.45" stroke-width="2" stroke-dasharray="14 10"/>'
            . '<rect x="76" y="135" width="290" height="36" rx="4" fill="' . $p['p1'] . '" fill-opacity="0.18" stroke="' . $p['p1'] . '"/>'
            . '<text x="221" y="159" text-anchor="middle" font-family="monospace" font-weight="700" font-size="16" fill="' . $p['txt'] . '" letter-spacing="3">OUTPLAY EVENT</text>'
            . '<text x="76" y="305" font-family="Arial Black, Impact, sans-serif" font-weight="900" font-size="' . $fontSize . '" fill="' . $p['txt'] . '" letter-spacing="3">' . $title . '</text>'
            . '<rect x="76" y="340" width="160" height="6" rx="3" fill="url(#accB)"/>'
            . '<text x="76" y="405" font-family="monospace" font-weight="700" font-size="24" fill="' . $p['p1'] . '" letter-spacing="5">' . $cat . '</text>'
            . '<text x="76" y="465" font-family="Arial, sans-serif" font-size="22" fill="' . $p['txt'] . '" opacity="0.78">COMPETE &bull; BUILD &bull; WIN &bull; GET CERTIFIED</text>'
            . '<rect x="76" y="520" width="230" height="52" rx="8" fill="url(#accB)"/>'
            . '<text x="191" y="553" text-anchor="middle" font-family="Arial, sans-serif" font-weight="700" font-size="18" fill="#0B0B10" letter-spacing="2">REGISTER NOW</text>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
