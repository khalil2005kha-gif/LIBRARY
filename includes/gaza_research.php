<?php

declare(strict_types=1);

const GAZA_PDF_MAX_BYTES = 25 * 1024 * 1024; // 25 MB, matching admin/books.php
const GAZA_PDF_UPLOAD_REL_DIR = 'assets/uploads/pdfs/';
const GAZA_RESEARCH_STATUSES = [
    'Discovered',
    'Pending Review',
    'Approved',
    'Published',
    'Rejected',
    'Link Only',
];

function gazaResearchFindCaBundle(): ?string
{
    $candidates = [
        (string) ini_get('curl.cainfo'),
        (string) ini_get('openssl.cafile'),
        'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
        'C:\\xampp\\phpMyAdmin\\vendor\\composer\\ca-bundle\\res\\cacert.pem',
        'C:\\xampp\\perl\\vendor\\lib\\Mozilla\\CA\\cacert.pem',
    ];
    foreach ($candidates as $path) {
        if ($path !== '' && is_file($path)) {
            return $path;
        }
    }
    return null;
}

function gazaResearchIsSafePublicUrl(string $url): bool
{
    $url = trim($url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($url);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return false;
    }
    if ($host === 'localhost' || str_ends_with($host, '.local')) {
        return false;
    }
    $ip = gethostbyname($host);
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }
    return true;
}

function gazaResearchHttpGet(string $url, int $timeout = 20): array
{
    if (!gazaResearchIsSafePublicUrl($url)) {
        return ['ok' => false, 'status' => 0, 'body' => '', 'content_type' => '', 'effective_url' => $url, 'error' => 'Invalid or unsafe URL.'];
    }

    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_USERAGENT      => 'KhalilLibraryResearch/1.0 (+https://localhost/boak)',
        CURLOPT_HTTPHEADER     => ['Accept: application/json, application/pdf, */*;q=0.8'],
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    $ca = gazaResearchFindCaBundle();
    if ($ca !== null) {
        $opts[CURLOPT_CAINFO] = $ca;
    }

    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $effectiveUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $err = curl_error($ch);
    curl_close($ch);

    if ($body === false || $err !== '') {
        return [
            'ok'            => false,
            'status'        => $status,
            'body'          => '',
            'content_type'  => $contentType,
            'effective_url' => $effectiveUrl ?: $url,
            'error'         => $err !== '' ? $err : 'HTTP request failed.',
        ];
    }

    return [
        'ok'            => $status >= 200 && $status < 400,
        'status'        => $status,
        'body'          => (string) $body,
        'content_type'  => $contentType,
        'effective_url' => $effectiveUrl ?: $url,
        'error'         => $status >= 400 ? ('HTTP ' . $status) : '',
    ];
}

function gazaResearchEvaluateLicense(?string $licenseRaw, ?string $licenseUrl = null): array
{
    $combined = strtolower(trim((string) $licenseRaw . ' ' . (string) $licenseUrl));

    $openPatterns = [
        'public-domain'                 => 'Public Domain',
        'publicdomain'                  => 'Public Domain',
        'cc0'                           => 'CC0 1.0 Public Domain',
        'cc-by-sa'                      => 'CC BY-SA',
        'licenses/by-sa'                => 'CC BY-SA',
        'cc-by-nc-sa'                   => 'CC BY-NC-SA',
        'licenses/by-nc-sa'             => 'CC BY-NC-SA',
        'cc-by-nc-nd'                   => 'CC BY-NC-ND',
        'licenses/by-nc-nd'             => 'CC BY-NC-ND',
        'cc-by-nc'                      => 'CC BY-NC',
        'licenses/by-nc'                => 'CC BY-NC',
        'cc-by-nd'                      => 'CC BY-ND',
        'licenses/by-nd'                => 'CC BY-ND',
        'cc-by'                         => 'CC BY',
        'licenses/by/'                  => 'CC BY',
        'publisher-specific-oa'         => 'Open Access (Publisher OA)',
        'implied-oa'                    => 'Open Access',
        'other-oa'                      => 'Open Access',
        'creative commons attribution'  => 'CC BY',
    ];

    foreach ($openPatterns as $needle => $label) {
        if (str_contains($combined, $needle)) {
            $resolvedUrl = trim((string) $licenseUrl);
            if ($resolvedUrl === '' && str_starts_with(strtolower(trim((string) $licenseRaw)), 'http')) {
                $resolvedUrl = trim((string) $licenseRaw);
            }
            return [
                'allowed'      => true,
                'license_type' => $label,
                'license_url'  => $resolvedUrl !== '' ? $resolvedUrl : null,
            ];
        }
    }

    return [
        'allowed'      => false,
        'license_type' => trim((string) $licenseRaw) !== '' ? trim((string) $licenseRaw) : 'Copyrighted / Unverified',
        'license_url'  => trim((string) $licenseUrl) !== '' ? trim((string) $licenseUrl) : null,
    ];
}

function gazaResearchIsRelevant(string $title, string $description = ''): bool
{
    $haystack = mb_strtolower($title . ' ' . $description, 'UTF-8');
    $requiredTerms = [
        'gaza', 'غزة', 'rafah', 'رفح', 'khan younis', 'خانيونس', 'خان يونس',
        'jabalia', 'جباليا', 'beit hanoun', 'بيت حانون', 'shuja', 'الشجاعية',
        'unrwa', 'الأونروا', 'gaza strip', 'قطاع غزة',
    ];
    foreach ($requiredTerms as $term) {
        if (mb_strpos($haystack, $term, 0, 'UTF-8') !== false) {
            return true;
        }
    }
    return false;
}

function gazaResearchDetectLanguage(string $text, ?string $hint = null): string
{
    if (preg_match('/\p{Arabic}/u', $text) === 1) {
        return 'ar';
    }
    $hintNorm = strtolower(trim((string) $hint));
    if (in_array($hintNorm, ['ar', 'ara', 'arabic'], true)) {
        return 'ar';
    }
    return 'en';
}

function gazaResearchGetCategoryMap(PDO $pdo): array
{
    $rows = $pdo->query('SELECT id, name FROM categories ORDER BY id ASC')->fetchAll();
    $map = [];
    foreach ($rows as $row) {
        $map[(string) $row['name']] = (int) $row['id'];
    }
    return $map;
}

function gazaResearchMapCategory(array $categoryMap, string $title, string $description = ''): ?int
{
    $text = mb_strtolower($title . ' ' . $description, 'UTF-8');

    $rules = [
        'التعليم والصحة في غزة' => ['health', 'hospital', 'medical', 'who', 'disease', 'mental', 'trauma', 'education', 'school', 'university', 'student', 'unicef', 'صحة', 'مستشفى', 'تعليم', 'مدارس', 'جامع'],
        'إعادة الإعمار والبنية التحتية' => ['reconstruct', 'infrastructure', 'housing', 'damage', 'water', 'sanitation', 'electricity', 'energy', 'rubble', 'إعمار', 'بنية تحتية', 'مياه', 'كهرباء', 'دمار'],
        'النزوح والأوضاع المدنية' => ['displac', 'refugee', 'civilian', 'shelter', 'famine', 'food security', 'unrwa', 'women', 'children', 'نزوح', 'لاجئ', 'مدني', 'أطفال', 'نساء', 'إيواء'],
        'توثيق تاريخي وحروب غزة' => ['2008', '2009', '2012', '2014', '2021', '2023', '2024', 'timeline', 'history', 'historical', 'cast lead', 'protective edge', 'تاريخ', 'حرب', 'عدوان', 'توثيق'],
        'تقارير إنسانية وإغاثية' => ['humanitarian', 'ocha', 'relief', 'aid', 'icrc', 'crisis', 'emergency', 'ceasefire', 'إنسان', 'إغاث', 'مساعدات', 'أزمة'],
        'أبحاث ودراسات أكاديمية' => ['study', 'research', 'analysis', 'journal', 'academic', 'impact', 'دراسة', 'بحث', 'تحليل'],
    ];

    foreach ($rules as $catName => $keywords) {
        if (!isset($categoryMap[$catName])) {
            continue;
        }
        foreach ($keywords as $kw) {
            if (mb_strpos($text, $kw, 0, 'UTF-8') !== false) {
                return $categoryMap[$catName];
            }
        }
    }

    foreach (['تقارير إنسانية وإغاثية', 'أبحاث ودراسات أكاديمية', 'توثيق تاريخي وحروب غزة'] as $fallback) {
        if (isset($categoryMap[$fallback])) {
            return $categoryMap[$fallback];
        }
    }
    return !empty($categoryMap) ? (int) reset($categoryMap) : null;
}

function gazaResearchReconstructOpenAlexAbstract(?array $invertedIndex): string
{
    if (empty($invertedIndex) || !is_array($invertedIndex)) {
        return '';
    }
    $words = [];
    foreach ($invertedIndex as $word => $positions) {
        if (!is_array($positions)) {
            continue;
        }
        foreach ($positions as $pos) {
            $words[(int) $pos] = (string) $word;
        }
    }
    if (empty($words)) {
        return '';
    }
    ksort($words);
    $text = implode(' ', $words);
    return mb_substr(trim($text), 0, 2000, 'UTF-8');
}

function gazaResearchSearchOpenAlex(string $query, ?string $langFilter, int $perPage = 25, int $page = 1): array
{
    $filter = 'open_access.is_oa:true,from_publication_date:2008-01-01';
    if ($langFilter === 'ar' || $langFilter === 'en') {
        $filter .= ',language:' . $langFilter;
    }

    $url = 'https://api.openalex.org/works?' . http_build_query([
        'search'   => $query,
        'filter'   => $filter,
        'per-page' => max(1, min(50, $perPage)),
        'page'     => max(1, $page),
        'select'   => 'id,title,publication_date,language,primary_location,open_access,authorships,abstract_inverted_index',
    ]);

    $resp = gazaResearchHttpGet($url, 20);
    if (!$resp['ok']) {
        return [];
    }

    $json = json_decode($resp['body'], true);
    if (!is_array($json) || empty($json['results']) || !is_array($json['results'])) {
        return [];
    }

    $items = [];
    foreach ($json['results'] as $work) {
        $title = trim(strip_tags((string) ($work['title'] ?? '')));
        if ($title === '') {
            continue;
        }

        $desc = gazaResearchReconstructOpenAlexAbstract($work['abstract_inverted_index'] ?? null);
        if (!gazaResearchIsRelevant($title, $desc)) {
            continue;
        }

        $primaryLoc = is_array($work['primary_location'] ?? null) ? $work['primary_location'] : [];
        $oa = is_array($work['open_access'] ?? null) ? $work['open_access'] : [];

        $pdfUrl = trim((string) ($primaryLoc['pdf_url'] ?? ''));
        if ($pdfUrl === '') {
            $oaUrl = trim((string) ($oa['oa_url'] ?? ''));
            if ($oaUrl !== '' && str_contains(strtolower($oaUrl), '.pdf')) {
                $pdfUrl = $oaUrl;
            }
        }

        $sourceUrl = trim((string) ($primaryLoc['landing_page_url'] ?? ($work['id'] ?? '')));
        if ($sourceUrl === '') {
            $sourceUrl = $pdfUrl;
        }
        if ($sourceUrl === '') {
            continue;
        }

        $authors = [];
        if (!empty($work['authorships']) && is_array($work['authorships'])) {
            foreach (array_slice($work['authorships'], 0, 3) as $a) {
                $name = trim((string) ($a['author']['display_name'] ?? ''));
                if ($name !== '') {
                    $authors[] = $name;
                }
            }
        }
        $sourceDisplay = trim((string) ($primaryLoc['source']['display_name'] ?? ''));
        $authorOrOrg = !empty($authors)
            ? implode(', ', $authors)
            : ($sourceDisplay !== '' ? $sourceDisplay : 'OpenAlex Repository');

        $licenseEval = gazaResearchEvaluateLicense(
            $primaryLoc['license'] ?? ($oa['oa_status'] ?? null),
            null
        );

        $lang = gazaResearchDetectLanguage($title . ' ' . $desc, $work['language'] ?? null);
        $pubDate = trim((string) ($work['publication_date'] ?? ''));

        $items[] = [
            'external_id'            => (string) ($work['id'] ?? ''),
            'title'                  => mb_substr($title, 0, 490, 'UTF-8'),
            'author_or_org'          => mb_substr($authorOrOrg, 0, 250, 'UTF-8'),
            'publication_date'       => $pubDate !== '' ? mb_substr($pubDate, 0, 20, 'UTF-8') : null,
            'language'               => $lang,
            'description'            => $desc !== '' ? $desc : null,
            'source_name'            => $sourceDisplay !== '' ? mb_substr($sourceDisplay, 0, 145, 'UTF-8') : 'OpenAlex',
            'source_url'             => mb_substr($sourceUrl, 0, 690, 'UTF-8'),
            'pdf_url'                => $pdfUrl !== '' ? mb_substr($pdfUrl, 0, 690, 'UTF-8') : null,
            'license_type'           => $licenseEval['license_type'],
            'license_url'            => $licenseEval['license_url'],
            'redistribution_allowed' => $licenseEval['allowed'] && $pdfUrl !== '' ? 1 : 0,
        ];
    }

    return $items;
}

function gazaResearchSearchDoaj(string $query, ?string $langFilter, int $pageSize = 20, int $page = 1): array
{
    $encodedQuery = rawurlencode($query);
    $url = 'https://doaj.org/api/search/articles/' . $encodedQuery . '?' . http_build_query([
        'pageSize' => max(1, min(50, $pageSize)),
        'page'     => max(1, $page),
    ]);

    $resp = gazaResearchHttpGet($url, 20);
    if (!$resp['ok']) {
        return [];
    }

    $json = json_decode($resp['body'], true);
    if (!is_array($json) || empty($json['results']) || !is_array($json['results'])) {
        return [];
    }

    $items = [];
    foreach ($json['results'] as $row) {
        $bib = is_array($row['bibjson'] ?? null) ? $row['bibjson'] : [];
        $title = trim(strip_tags((string) ($bib['title'] ?? '')));
        if ($title === '') {
            continue;
        }
        $desc = trim(strip_tags((string) ($bib['abstract'] ?? '')));
        if (!gazaResearchIsRelevant($title, $desc)) {
            continue;
        }

        $year = trim((string) ($bib['year'] ?? ''));
        if ($year !== '' && (int) $year > 0 && (int) $year < 2008) {
            continue;
        }

        $langList = is_array($bib['journal']['language'] ?? null) ? $bib['journal']['language'] : [];
        $langHint = !empty($langList) ? (string) $langList[0] : null;
        $lang = gazaResearchDetectLanguage($title . ' ' . $desc, $langHint);
        if (($langFilter === 'ar' || $langFilter === 'en') && $lang !== $langFilter) {
            continue;
        }

        $pdfUrl = '';
        $sourceUrl = '';
        if (!empty($bib['link']) && is_array($bib['link'])) {
            foreach ($bib['link'] as $lnk) {
                $u = trim((string) ($lnk['url'] ?? ''));
                if ($u === '') {
                    continue;
                }
                if ($sourceUrl === '') {
                    $sourceUrl = $u;
                }
                $ct = strtolower((string) ($lnk['content_type'] ?? ''));
                if (str_contains($ct, 'pdf') || str_contains(strtolower($u), '.pdf')) {
                    $pdfUrl = $u;
                    break;
                }
            }
        }
        if ($sourceUrl === '') {
            $sourceUrl = 'https://doaj.org/article/' . (string) ($row['id'] ?? '');
        }

        $authors = [];
        if (!empty($bib['author']) && is_array($bib['author'])) {
            foreach (array_slice($bib['author'], 0, 3) as $a) {
                $n = trim((string) ($a['name'] ?? ''));
                if ($n !== '') {
                    $authors[] = $n;
                }
            }
        }
        $journalTitle = trim((string) ($bib['journal']['title'] ?? 'DOAJ Journal'));
        $authorOrOrg = !empty($authors) ? implode(', ', $authors) : $journalTitle;

        $licRaw = '';
        $licUrl = '';
        if (!empty($bib['license']) && is_array($bib['license'][0] ?? null)) {
            $licRaw = (string) ($bib['license'][0]['type'] ?? '');
            $licUrl = (string) ($bib['license'][0]['url'] ?? '');
        }
        $licenseEval = gazaResearchEvaluateLicense($licRaw, $licUrl);

        $items[] = [
            'external_id'            => 'doaj:' . (string) ($row['id'] ?? ''),
            'title'                  => mb_substr($title, 0, 490, 'UTF-8'),
            'author_or_org'          => mb_substr($authorOrOrg, 0, 250, 'UTF-8'),
            'publication_date'       => $year !== '' ? $year : null,
            'language'               => $lang,
            'description'            => $desc !== '' ? mb_substr($desc, 0, 2000, 'UTF-8') : null,
            'source_name'            => mb_substr($journalTitle, 0, 145, 'UTF-8'),
            'source_url'             => mb_substr($sourceUrl, 0, 690, 'UTF-8'),
            'pdf_url'                => $pdfUrl !== '' ? mb_substr($pdfUrl, 0, 690, 'UTF-8') : null,
            'license_type'           => $licenseEval['license_type'],
            'license_url'            => $licenseEval['license_url'],
            'redistribution_allowed' => $licenseEval['allowed'] && $pdfUrl !== '' ? 1 : 0,
        ];
    }

    return $items;
}

function gazaResearchSearchCrossref(string $query, int $rows = 20): array
{
    $url = 'https://api.crossref.org/works?' . http_build_query([
        'query'  => $query,
        'filter' => 'from-pub-date:2008-01-01,has-full-text:true',
        'rows'   => max(1, min(40, $rows)),
    ]);

    $resp = gazaResearchHttpGet($url, 20);
    if (!$resp['ok']) {
        return [];
    }

    $json = json_decode($resp['body'], true);
    if (!is_array($json) || empty($json['message']['items']) || !is_array($json['message']['items'])) {
        return [];
    }

    $items = [];
    foreach ($json['message']['items'] as $work) {
        $titleArr = is_array($work['title'] ?? null) ? $work['title'] : [];
        $title = trim(strip_tags((string) ($titleArr[0] ?? '')));
        if ($title === '') {
            continue;
        }
        $desc = trim(strip_tags((string) ($work['abstract'] ?? '')));
        if (!gazaResearchIsRelevant($title, $desc)) {
            continue;
        }

        $pdfUrl = '';
        if (!empty($work['link']) && is_array($work['link'])) {
            foreach ($work['link'] as $lnk) {
                $ct = strtolower((string) ($lnk['content-type'] ?? ''));
                $u = trim((string) ($lnk['URL'] ?? ''));
                if ($u !== '' && (str_contains($ct, 'pdf') || str_contains(strtolower($u), '.pdf'))) {
                    $pdfUrl = $u;
                    break;
                }
            }
        }

        $sourceUrl = trim((string) ($work['URL'] ?? ''));
        if ($sourceUrl === '') {
            $sourceUrl = $pdfUrl;
        }
        if ($sourceUrl === '') {
            continue;
        }

        $licUrl = '';
        if (!empty($work['license']) && is_array($work['license'][0] ?? null)) {
            $licUrl = (string) ($work['license'][0]['URL'] ?? '');
        }
        $licenseEval = gazaResearchEvaluateLicense(null, $licUrl);

        $publisher = trim((string) ($work['publisher'] ?? 'Crossref'));
        $authors = [];
        if (!empty($work['author']) && is_array($work['author'])) {
            foreach (array_slice($work['author'], 0, 3) as $a) {
                $name = trim(((string) ($a['given'] ?? '')) . ' ' . ((string) ($a['family'] ?? '')));
                if ($name !== '') {
                    $authors[] = $name;
                }
            }
        }
        $authorOrOrg = !empty($authors) ? implode(', ', $authors) : $publisher;

        $dateParts = $work['published']['date-parts'][0] ?? ($work['created']['date-parts'][0] ?? []);
        $pubDate = !empty($dateParts) ? implode('-', array_map('strval', $dateParts)) : null;
        $lang = gazaResearchDetectLanguage($title . ' ' . $desc, $work['language'] ?? null);

        $items[] = [
            'external_id'            => 'doi:' . (string) ($work['DOI'] ?? ''),
            'title'                  => mb_substr($title, 0, 490, 'UTF-8'),
            'author_or_org'          => mb_substr($authorOrOrg, 0, 250, 'UTF-8'),
            'publication_date'       => $pubDate !== null ? mb_substr($pubDate, 0, 20, 'UTF-8') : null,
            'language'               => $lang,
            'description'            => $desc !== '' ? mb_substr($desc, 0, 2000, 'UTF-8') : null,
            'source_name'            => mb_substr($publisher, 0, 145, 'UTF-8'),
            'source_url'             => mb_substr($sourceUrl, 0, 690, 'UTF-8'),
            'pdf_url'                => $pdfUrl !== '' ? mb_substr($pdfUrl, 0, 690, 'UTF-8') : null,
            'license_type'           => $licenseEval['license_type'],
            'license_url'            => $licenseEval['license_url'],
            'redistribution_allowed' => $licenseEval['allowed'] && $pdfUrl !== '' ? 1 : 0,
        ];
    }

    return $items;
}

function gazaResearchSaveDiscoveredItems(PDO $pdo, array $items, string $topicTag = ''): array
{
    $categoryMap = gazaResearchGetCategoryMap($pdo);
    $checkUrlStmt = $pdo->prepare('SELECT id FROM gaza_pdf_research WHERE source_url = :url LIMIT 1');
    $checkExtStmt = $pdo->prepare('SELECT id FROM gaza_pdf_research WHERE external_id = :ext LIMIT 1');
    $checkTitleStmt = $pdo->prepare('SELECT id FROM gaza_pdf_research WHERE LOWER(title) = LOWER(:title) LIMIT 1');

    $insStmt = $pdo->prepare(
        'INSERT INTO gaza_pdf_research
            (external_id, title, author_or_org, publication_date, language, description,
             category_id, topic_tag, source_name, source_url, pdf_url,
             license_type, license_url, redistribution_allowed, status)
         VALUES
            (:external_id, :title, :author_or_org, :publication_date, :language, :description,
             :category_id, :topic_tag, :source_name, :source_url, :pdf_url,
             :license_type, :license_url, :redistribution_allowed, :status)'
    );

    $inserted = 0;
    $skippedDup = 0;

    foreach ($items as $item) {
        $sourceUrl = trim((string) ($item['source_url'] ?? ''));
        $title = trim((string) ($item['title'] ?? ''));
        $extId = trim((string) ($item['external_id'] ?? ''));

        if ($sourceUrl === '' || $title === '') {
            continue;
        }

        $checkUrlStmt->execute([':url' => $sourceUrl]);
        if ($checkUrlStmt->fetchColumn() !== false) {
            $skippedDup++;
            continue;
        }

        if ($extId !== '') {
            $checkExtStmt->execute([':ext' => $extId]);
            if ($checkExtStmt->fetchColumn() !== false) {
                $skippedDup++;
                continue;
            }
        }

        $checkTitleStmt->execute([':title' => $title]);
        if ($checkTitleStmt->fetchColumn() !== false) {
            $skippedDup++;
            continue;
        }

        $catId = gazaResearchMapCategory($categoryMap, $title, (string) ($item['description'] ?? ''));
        $allowed = !empty($item['redistribution_allowed']) && !empty($item['pdf_url']);
        $status = $allowed ? 'Discovered' : 'Link Only';

        $insStmt->execute([
            ':external_id'            => $extId !== '' ? $extId : null,
            ':title'                  => $title,
            ':author_or_org'          => $item['author_or_org'] ?? 'Unknown',
            ':publication_date'       => $item['publication_date'] ?? null,
            ':language'               => $item['language'] ?? 'en',
            ':description'            => $item['description'] ?? null,
            ':category_id'            => $catId,
            ':topic_tag'              => $topicTag !== '' ? mb_substr($topicTag, 0, 100, 'UTF-8') : null,
            ':source_name'            => $item['source_name'] ?? 'Open Repository',
            ':source_url'             => $sourceUrl,
            ':pdf_url'                => $item['pdf_url'] ?? null,
            ':license_type'           => $item['license_type'] ?? null,
            ':license_url'            => $item['license_url'] ?? null,
            ':redistribution_allowed' => $allowed ? 1 : 0,
            ':status'                 => $status,
        ]);
        $inserted++;
    }

    return ['inserted' => $inserted, 'skipped_duplicates' => $skippedDup];
}

function gazaResearchRunDiscovery(PDO $pdo, string $customQuery = '', string $lang = 'all', int $targetLimit = 100): array
{
    $targetLimit = max(1, min(100, $targetLimit));
    $totalInserted = 0;
    $totalSkipped = 0;

    $queries = [];
    if (trim($customQuery) !== '') {
        $queries[] = ['q' => trim($customQuery), 'tag' => 'Custom Search', 'lang' => $lang];
    } else {
        $queries = [
            ['q' => 'Gaza war humanitarian OCHA UNRWA', 'tag' => 'Humanitarian Reports', 'lang' => $lang],
            ['q' => 'Gaza Strip displacement civilian impact 2023 2024', 'tag' => 'Displacement & Civilian Impact', 'lang' => $lang],
            ['q' => 'Gaza healthcare hospitals WHO UNICEF war', 'tag' => 'Healthcare & Education', 'lang' => $lang],
            ['q' => 'Gaza reconstruction infrastructure damage 2014 2021 2023', 'tag' => 'Reconstruction & Infrastructure', 'lang' => $lang],
            ['q' => 'Gaza Strip education schools conflict', 'tag' => 'Education Impact', 'lang' => $lang],
            ['q' => 'Gaza Strip 2008 2009 2014 war timeline history', 'tag' => 'Historical Documentation', 'lang' => $lang],
            ['q' => 'غزة حرب تقارير إنسانية', 'tag' => 'Arabic Reports', 'lang' => 'ar'],
            ['q' => 'قطاع غزة النزوح التعليم الصحة', 'tag' => 'Arabic Research', 'lang' => 'ar'],
        ];
    }

    foreach ($queries as $qItem) {
        if ($totalInserted >= $targetLimit) {
            break;
        }
        $qLang = $qItem['lang'] === 'all' ? null : $qItem['lang'];
        $batch = [];

        $oa = gazaResearchSearchOpenAlex($qItem['q'], $qLang, 25, 1);
        $batch = array_merge($batch, $oa);

        $doaj = gazaResearchSearchDoaj($qItem['q'], $qLang, 15, 1);
        $batch = array_merge($batch, $doaj);

        if ($qLang !== 'ar') {
            $cr = gazaResearchSearchCrossref($qItem['q'], 15);
            $batch = array_merge($batch, $cr);
        }

        // Prioritize items with direct PDF URLs and open redistribution
        usort($batch, static function (array $a, array $b): int {
            return ($b['redistribution_allowed'] ?? 0) <=> ($a['redistribution_allowed'] ?? 0);
        });

        $remaining = $targetLimit - $totalInserted;
        if (count($batch) > $remaining) {
            $batch = array_slice($batch, 0, $remaining);
        }

        $res = gazaResearchSaveDiscoveredItems($pdo, $batch, $qItem['tag']);
        $totalInserted += $res['inserted'];
        $totalSkipped += $res['skipped_duplicates'];
    }

    return [
        'inserted'           => $totalInserted,
        'skipped_duplicates' => $totalSkipped,
    ];
}

function gazaResearchDownloadAndVerifyPdf(string $pdfUrl): array
{
    if (!gazaResearchIsSafePublicUrl($pdfUrl)) {
        return ['ok' => false, 'error' => 'رابط PDF غير صالح أو غير آمن.'];
    }

    $tmpPath = tempnam(sys_get_temp_dir(), 'gaza_pdf_');
    if ($tmpPath === false) {
        return ['ok' => false, 'error' => 'تعذر إنشاء ملف مؤقت للفحص.'];
    }

    $fp = fopen($tmpPath, 'wb');
    if ($fp === false) {
        @unlink($tmpPath);
        return ['ok' => false, 'error' => 'تعذر فتح الملف المؤقت للكتابة.'];
    }

    $ch = curl_init($pdfUrl);
    $opts = [
        CURLOPT_FILE           => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 45,
        CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_USERAGENT      => 'KhalilLibraryResearch/1.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_NOPROGRESS     => false,
        CURLOPT_PROGRESSFUNCTION => static function ($resource, $dlTotal, $dlNow): int {
            if ($dlNow > GAZA_PDF_MAX_BYTES) {
                return 1; // abort download if exceeds 25 MB
            }
            return 0;
        },
    ];
    $ca = gazaResearchFindCaBundle();
    if ($ca !== null) {
        $opts[CURLOPT_CAINFO] = $ca;
    }
    curl_setopt_array($ch, $opts);
    $execOk = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);
    fclose($fp);

    if (!$execOk || $httpCode < 200 || $httpCode >= 400) {
        @unlink($tmpPath);
        return ['ok' => false, 'error' => 'فشل تحميل الملف من المصدر (' . ($curlErr ?: 'HTTP ' . $httpCode) . ').'];
    }

    $size = @filesize($tmpPath);
    if ($size === false || $size < 1024 || $size > GAZA_PDF_MAX_BYTES) {
        @unlink($tmpPath);
        return ['ok' => false, 'error' => 'حجم الملف غير صالح أو يتجاوز 25 ميجابايت.'];
    }

    $fh = fopen($tmpPath, 'rb');
    $header = $fh ? fread($fh, 16) : '';
    if ($fh) {
        fclose($fh);
    }
    if (!str_starts_with((string) $header, '%PDF-')) {
        @unlink($tmpPath);
        return ['ok' => false, 'error' => 'الملف المحمل لا يطابق توقيع PDF القياسي (%PDF-).'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);
    if ($mime !== 'application/pdf') {
        @unlink($tmpPath);
        return ['ok' => false, 'error' => 'نوع MIME للملف ليس application/pdf.'];
    }

    $rawContent = @file_get_contents($tmpPath);
    if ($rawContent === false || preg_match('/<\?php|<script\b/i', $rawContent) === 1) {
        @unlink($tmpPath);
        return ['ok' => false, 'error' => 'تم رفض الملف لاحتوائه على بنية غير آمنة.'];
    }

    $pageCount = null;
    if (preg_match_all('/\/Type\s*\/Page\b(?!s)/', $rawContent, $matches)) {
        $pageCount = max(1, count($matches[0]));
    }

    $sha256 = hash_file('sha256', $tmpPath);
    if ($sha256 === false) {
        @unlink($tmpPath);
        return ['ok' => false, 'error' => 'تعذر حساب البصمة الرقمية للملف.'];
    }

    $uploadDir = __DIR__ . '/../' . GAZA_PDF_UPLOAD_REL_DIR;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . '.pdf';
    $destPath = $uploadDir . $filename;
    if (!@rename($tmpPath, $destPath)) {
        if (!@copy($tmpPath, $destPath)) {
            @unlink($tmpPath);
            return ['ok' => false, 'error' => 'تعذر حفظ ملف PDF في مجلد التخزين الآمن.'];
        }
        @unlink($tmpPath);
    }

    return [
        'ok'         => true,
        'rel_path'   => GAZA_PDF_UPLOAD_REL_DIR . $filename,
        'size_bytes' => (int) $size,
        'sha256'     => $sha256,
        'page_count' => $pageCount,
    ];
}

function gazaResearchImportToPending(PDO $pdo, int $researchId): array
{
    $stmt = $pdo->prepare('SELECT * FROM gaza_pdf_research WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $researchId]);
    $item = $stmt->fetch();
    if (!$item) {
        return ['ok' => false, 'error' => 'السجل غير موجود.'];
    }

    if ((int) $item['redistribution_allowed'] !== 1 || empty($item['pdf_url'])) {
        $upd = $pdo->prepare("UPDATE gaza_pdf_research SET status = 'Link Only' WHERE id = :id");
        $upd->execute([':id' => $researchId]);
        return ['ok' => true, 'status' => 'Link Only', 'message' => 'الترخيص لا يسمح بإعادة الاستضافة؛ تم حفظه كرابط مصدر فقط (Link Only).'];
    }

    if (!empty($item['local_pdf_path']) && is_file(__DIR__ . '/../' . $item['local_pdf_path'])) {
        $upd = $pdo->prepare("UPDATE gaza_pdf_research SET status = 'Pending Review' WHERE id = :id AND status = 'Discovered'");
        $upd->execute([':id' => $researchId]);
        return ['ok' => true, 'status' => 'Pending Review', 'message' => 'الملف محمل مسبقاً وجاهز للمراجعة.'];
    }

    $dl = gazaResearchDownloadAndVerifyPdf((string) $item['pdf_url']);
    if (!$dl['ok']) {
        $upd = $pdo->prepare("UPDATE gaza_pdf_research SET status = 'Link Only', review_notes = :note WHERE id = :id");
        $upd->execute([
            ':note' => 'تعذر تنزيل PDF مباشرة: ' . $dl['error'],
            ':id'   => $researchId,
        ]);
        return ['ok' => false, 'error' => $dl['error'] . ' (تم تحويله إلى Link Only).'];
    }

    $dupStmt = $pdo->prepare('SELECT id, title FROM gaza_pdf_research WHERE file_hash_sha256 = :hash AND id != :id LIMIT 1');
    $dupStmt->execute([':hash' => $dl['sha256'], ':id' => $researchId]);
    $dupRow = $dupStmt->fetch();
    if ($dupRow) {
        @unlink(__DIR__ . '/../' . $dl['rel_path']);
        $rej = $pdo->prepare("UPDATE gaza_pdf_research SET status = 'Rejected', review_notes = :note WHERE id = :id");
        $rej->execute([
            ':note' => 'ملف مكرر مطابق للسجل #' . $dupRow['id'] . ' (' . $dupRow['title'] . ')',
            ':id'   => $researchId,
        ]);
        return ['ok' => false, 'error' => 'تم اكتشاف ملف PDF مكرر مطابق لسجل آخر، وتم رفض التكرار.'];
    }

    $upd = $pdo->prepare(
        "UPDATE gaza_pdf_research
         SET local_pdf_path = :path,
             file_size_bytes = :size,
             file_hash_sha256 = :hash,
             page_count = :pages,
             status = 'Pending Review'
         WHERE id = :id"
    );
    $upd->execute([
        ':path'  => $dl['rel_path'],
        ':size'  => $dl['size_bytes'],
        ':hash'  => $dl['sha256'],
        ':pages' => $dl['page_count'],
        ':id'    => $researchId,
    ]);

    return ['ok' => true, 'status' => 'Pending Review', 'message' => 'تم تنزيل الملف وفحصه أمنياً وهو بانتظار المراجعة.'];
}

function gazaResearchApprove(PDO $pdo, int $researchId, int $adminId, ?int $categoryId = null, ?string $notes = null): array
{
    $stmt = $pdo->prepare('SELECT * FROM gaza_pdf_research WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $researchId]);
    $item = $stmt->fetch();
    if (!$item) {
        return ['ok' => false, 'error' => 'السجل غير موجود.'];
    }
    if (empty($item['local_pdf_path']) || !is_file(__DIR__ . '/../' . $item['local_pdf_path'])) {
        return ['ok' => false, 'error' => 'يجب استيراد ملف PDF والتحقق منه أولاً قبل الاعتماد.'];
    }

    $upd = $pdo->prepare(
        "UPDATE gaza_pdf_research
         SET status = 'Approved',
             category_id = COALESCE(:cat_id, category_id),
             reviewed_by = :admin_id,
             review_notes = COALESCE(:notes, review_notes)
         WHERE id = :id"
    );
    $upd->execute([
        ':cat_id'   => $categoryId && $categoryId > 0 ? $categoryId : null,
        ':admin_id' => $adminId,
        ':notes'    => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
        ':id'       => $researchId,
    ]);

    return ['ok' => true, 'message' => 'تم اعتماد الوثيقة وهي جاهزة للنشر.'];
}

function gazaResearchPublish(PDO $pdo, int $researchId, int $adminId): array
{
    $stmt = $pdo->prepare('SELECT * FROM gaza_pdf_research WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $researchId]);
    $item = $stmt->fetch();
    if (!$item) {
        return ['ok' => false, 'error' => 'السجل غير موجود.'];
    }
    if ($item['status'] !== 'Approved') {
        return ['ok' => false, 'error' => 'لا يمكن نشر الوثيقة إلا بعد اعتمادها (Approved).'];
    }
    if ((int) $item['redistribution_allowed'] !== 1 || empty($item['local_pdf_path'])) {
        return ['ok' => false, 'error' => 'هذه الوثيقة غير مؤهلة للنشر المحلي.'];
    }
    if (!empty($item['book_id'])) {
        return ['ok' => false, 'error' => 'هذه الوثيقة منشورة بالفعل في المكتبة.'];
    }

    $pdo->beginTransaction();
    try {
        $insBook = $pdo->prepare(
            'INSERT INTO books
                (title, author, language, publication_date, description, cover_image, pdf_file, page_count, category_id, source_url, license_info, research_item_id)
             VALUES
                (:title, :author, :language, :pub_date, :description, :cover_image, :pdf_file, :page_count, :category_id, :source_url, :license_info, :research_id)'
        );
        $insBook->execute([
            ':title'       => mb_substr((string) $item['title'], 0, 255, 'UTF-8'),
            ':author'      => mb_substr((string) $item['author_or_org'], 0, 150, 'UTF-8'),
            ':language'    => $item['language'],
            ':pub_date'    => $item['publication_date'],
            ':description' => $item['description'],
            ':cover_image' => $item['cover_image'],
            ':pdf_file'    => $item['local_pdf_path'],
            ':page_count'  => $item['page_count'],
            ':category_id' => $item['category_id'],
            ':source_url'  => $item['source_url'],
            ':license_info'=> $item['license_type'],
            ':research_id' => $researchId,
        ]);
        $bookId = (int) $pdo->lastInsertId();

        $updRes = $pdo->prepare(
            "UPDATE gaza_pdf_research
             SET status = 'Published', book_id = :book_id, reviewed_by = :admin_id
             WHERE id = :id"
        );
        $updRes->execute([
            ':book_id'  => $bookId,
            ':admin_id' => $adminId,
            ':id'       => $researchId,
        ]);

        $audit = $pdo->prepare(
            "INSERT INTO admin_audit_logs (admin_id, action, target_type, target_id, details)
             VALUES (:admin_id, 'publish_gaza_research', 'book', :target_id, :details)"
        );
        $audit->execute([
            ':admin_id'  => $adminId,
            ':target_id' => $bookId,
            ':details'   => 'Published research #' . $researchId . ': ' . mb_substr((string) $item['title'], 0, 180, 'UTF-8'),
        ]);

        $pdo->commit();
        return ['ok' => true, 'book_id' => $bookId, 'message' => 'تم نشر الوثيقة في مكتبة الكتب بنجاح.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Publish gaza research error: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'حدث خطأ أثناء نشر الوثيقة في المكتبة.'];
    }
}

function gazaResearchReject(PDO $pdo, int $researchId, int $adminId, ?string $notes = null): array
{
    $stmt = $pdo->prepare('SELECT local_pdf_path, status FROM gaza_pdf_research WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $researchId]);
    $item = $stmt->fetch();
    if (!$item) {
        return ['ok' => false, 'error' => 'السجل غير موجود.'];
    }
    if ($item['status'] === 'Published') {
        return ['ok' => false, 'error' => 'لا يمكن رفض وثيقة منشورة بالفعل.'];
    }

    if (!empty($item['local_pdf_path'])) {
        $fullPath = realpath(__DIR__ . '/../' . $item['local_pdf_path']);
        $pdfRoot = realpath(__DIR__ . '/../' . GAZA_PDF_UPLOAD_REL_DIR);
        if ($fullPath && $pdfRoot && str_starts_with($fullPath, $pdfRoot) && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    $upd = $pdo->prepare(
        "UPDATE gaza_pdf_research
         SET status = 'Rejected',
             local_pdf_path = NULL,
             reviewed_by = :admin_id,
             review_notes = COALESCE(:notes, review_notes)
         WHERE id = :id"
    );
    $upd->execute([
        ':admin_id' => $adminId,
        ':notes'    => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
        ':id'       => $researchId,
    ]);

    return ['ok' => true, 'message' => 'تم رفض الوثيقة وحذف أي ملف مؤقت مرتبط بها.'];
}
