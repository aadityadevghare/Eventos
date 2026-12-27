<?php

namespace App\Controllers;

use App\Models\EventModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * SeoController
 * Serves dynamic robots.txt, XML sitemap, and llms.txt (AEO) without exposing internal routes.
 */
class SeoController extends BaseController
{
    public function robots(): ResponseInterface
    {
        $base = rtrim(base_url('/'), '/') . '/';
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Allow: /verify-certificate',
            'Disallow: /admin/',
            'Disallow: /president/',
            'Disallow: /teacher/',
            'Disallow: /judge/',
            'Disallow: /student/',
            'Disallow: /laboratories/',
            'Disallow: /certificates/',
            'Disallow: /passes/',
            'Disallow: /expenses/',
            'Disallow: /reports/',
            'Disallow: /chatbot/',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /verify-email',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /staff-portal-login',
            'Disallow: /super-vault-login',
            'Disallow: /setup',
            'Disallow: /profile',
            'Disallow: /notifications',
            'Disallow: /dashboard',
            'Disallow: /validate-email',
            '',
            'Sitemap: ' . $base . 'sitemap.xml',
        ];

        return $this->response
            ->setStatusCode(200)
            ->setContentType('text/plain', 'UTF-8')
            ->setBody(implode("\n", $lines) . "\n");
    }

    public function sitemap(): ResponseInterface
    {
        $base    = rtrim(base_url('/'), '/') . '/';
        $lastmod = gmdate('Y-m-d');

        $urls = [
            ['loc' => $base, 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => $base . 'verify-certificate', 'changefreq' => 'weekly', 'priority' => '0.8'],
        ];

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($urls as $u) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
            $xml[] = '    <lastmod>' . $lastmod . '</lastmod>';
            $xml[] = '    <changefreq>' . $u['changefreq'] . '</changefreq>';
            $xml[] = '    <priority>' . $u['priority'] . '</priority>';
            $xml[] = '  </url>';
        }
        $xml[] = '</urlset>';

        return $this->response
            ->setStatusCode(200)
            ->setContentType('application/xml', 'UTF-8')
            ->setBody(implode("\n", $xml) . "\n");
    }

    public function llms(): ResponseInterface
    {
        $base   = rtrim(base_url('/'), '/') . '/';
        $events = [];
        try {
            $events = (new EventModel($this->db))->getPublicFeatured(6);
        } catch (\Throwable $e) {
        }

        $out = [
            '# OUTPLAY — Event Management, Hackathon Evaluation & Automation Platform',
            '',
            '> Built by AADITYA SANTOSH DEVGHARE and SONAL KAMLESH TRIPATHI.',
            '',
            'OUTPLAY is an end-to-end campus and technical competition management platform supporting hackathons, coding sprints, robotics challenges, esports brackets, anonymous blind jury evaluation, 3D laboratory seat allocation, QR-verified event passes, and tamper-evident digital certificates.',
            '',
            '## Authors',
            '- AADITYA SANTOSH DEVGHARE',
            '- SONAL KAMLESH TRIPATHI',
            '',
            '## Core Capabilities',
            '- **Competition & Hackathon Lifecycle**: Multi-round event orchestration, configurable rubrics, topic generation, and automated ranking.',
            '- **Anonymous Blind Evaluation**: Projects are anonymized with masked team and college identities during judging.',
            '- **3D Laboratory Allocation**: Visual workstation seating grid with participant and judge assignments.',
            '- **QR Gate Passes & Certificate Verification**: Instant QR check-in validation and public certificate authenticity lookup.',
            '',
            '## Public Pages',
            "- [Platform Home]({$base}): Live competition showcase, tracks, and interactive sandbox.",
            "- [Certificate Verification]({$base}verify-certificate): Verify issued participant and winner certificates by ID or QR code.",
            '',
        ];

        if ($events !== []) {
            $out[] = '## Featured Events';
            foreach ($events as $ev) {
                $title = trim((string) ($ev['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $venue = trim((string) ($ev['venue'] ?? 'Campus Arena'));
                $date  = ! empty($ev['start_date']) ? date('d M Y', strtotime((string) $ev['start_date'])) : 'Scheduled';
                $out[] = "- **{$title}** — {$date} ({$venue})";
            }
            $out[] = '';
        }

        return $this->response
            ->setStatusCode(200)
            ->setContentType('text/plain', 'UTF-8')
            ->setBody(implode("\n", $out));
    }
}
