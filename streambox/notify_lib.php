<?php
// Discord notifier helpers (Streambox): Hungarian cards for new movies and seasons.

require_once __DIR__ . '/lang.php';
// Discord texts in the shared language (lang.php): Hungarian or English
function nf_t($hu, $en) { return mt_lang_discord() === 'en' ? $en : $hu; }
function nf_dec() { return mt_lang_discord() === 'en' ? '.' : ','; }
const NF_FIELDS = 'Overview,Genres,People,MediaStreams,MediaSources,DateCreated,OriginalTitle,ProductionYear,ProviderIds';
// what a movie or an episode is, independent of its file: a replaced file gets a new Jellyfin item, but the same key (2026-10-20)
function nf_key_movie($m) { $p = (array)($m['ProviderIds'] ?? []); foreach (['Tmdb', 'Imdb', 'Tvdb'] as $k) { if (!empty($p[$k])) { return 'm:' . strtolower($k) . ':' . $p[$k]; } } $n = strtolower(trim((string)($m['Name'] ?? ''))); return $n !== '' ? 'm:' . $n . ':' . (int)($m['ProductionYear'] ?? 0) : ''; }
function nf_key_ep($e) { if (!isset($e['IndexNumber']) || (string)($e['SeriesId'] ?? '') === '') { return ''; } return 'e:' . $e['SeriesId'] . ':' . (int)($e['ParentIndexNumber'] ?? 0) . ':' . (int)$e['IndexNumber'] . (isset($e['IndexNumberEnd']) ? '-' . (int)$e['IndexNumberEnd'] : ''); }

function nf_cfg() {
    $c = [
        'jf_host' => '127.0.0.1', 'jf_port' => '8096', 'jf_key' => '', 'jf_url' => '',
        'notify' => '0', 'dc_movies' => '', 'dc_series' => '', 'notify_settle' => '5', 'notify_wait' => '30',
        'weekly' => '0', 'dc_weekly' => '', 'weekly_day' => '5', 'weekly_hour' => '18', 'dc_hu' => '',
        'dc_imdb' => '', 'wk_web_dir' => '', 'jx_on' => '1',
    ];
    $f = '/boot/config/plugins/streambox/settings.cfg';
    if (is_file($f)) {
        $x = @parse_ini_file($f);
        if (is_array($x)) { $c = array_merge($c, $x); }
    }
    return $c;
}

function nf_on($v) { return in_array(strtolower(trim((string)$v)), ['1', 'yes', 'true', 'on'], true); }

function nf_hook($u) {
    $u = trim((string)$u);
    return preg_match('#^https://(?:discord|discordapp)\.com/api/webhooks/\d{15,25}/[A-Za-z0-9_\-]{20,120}$#', $u) ? $u : '';
}

function nf_log($m) {
    $f = '/tmp/streambox_notify.log';
    $lines = is_file($f) ? (array)@file($f, FILE_IGNORE_NEW_LINES) : [];
    $lines[] = date('Y-m-d H:i:s') . ' ' . $m;
    @file_put_contents($f, implode("\n", array_slice($lines, -100)) . "\n");
}

// ---- Jellyfin ---------------------------------------------------------------------------------
function nf_get($cfg, $path) {
    $ch = curl_init('http://' . $cfg['jf_host'] . ':' . (int)$cfg['jf_port'] . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 25,
        CURLOPT_HTTPHEADER => ['Authorization: MediaBrowser Token="' . $cfg['jf_key'] . '"', 'Accept: */*'],
    ]);
    $b = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200 && is_string($b)) ? $b : null;
}

function nf_json($cfg, $path) {
    $b = nf_get($cfg, $path);
    if ($b === null) { return null; }
    $d = json_decode($b, true);
    return is_array($d) ? $d : null;
}

function nf_item($cfg, $id) {
    if ($id === '' || !preg_match('/^[0-9a-fA-F\-]{32,36}$/', $id)) { return null; }
    $d = nf_json($cfg, '/Items?Ids=' . rawurlencode($id) . '&Fields=' . NF_FIELDS);
    return (is_array($d) && !empty($d['Items'][0])) ? $d['Items'][0] : null;
}

function nf_image($cfg, $id, $type, $w) {
    $p = '/Items/' . rawurlencode($id) . '/Images/' . $type . ($type === 'Backdrop' ? '/0' : '')
       . '?maxWidth=' . (int)$w . '&quality=90&format=Jpg';
    $b = nf_get($cfg, $p);
    return ($b !== null && strlen($b) > 500 && strlen($b) < 7000000) ? $b : null;
}

function nf_info($cfg) {
    static $info = null;
    if ($info === null) {
        $d = nf_json($cfg, '/System/Info/Public');
        $info = ['Version' => (string)($d['Version'] ?? ''), 'Id' => (string)($d['Id'] ?? '')];
    }
    return $info;
}

function nf_link($cfg, $id) {
    $base = rtrim(trim((string)$cfg['jf_url']), '/');
    if ($base === '') { return ''; }
    $info = nf_info($cfg);
    return $base . '/web/#/details?id=' . $id . ($info['Id'] !== '' ? '&serverId=' . $info['Id'] : '');
}

function nf_ts($iso) {
    $t = strtotime(preg_replace('/\.\d+/', '', (string)$iso));
    return $t === false ? 0 : (int)$t;
}

function nf_ready($item) {
    return $item !== null && trim((string)($item['Overview'] ?? '')) !== '' && !empty($item['ImageTags']['Primary']);
}

// ---- text helpers -----------------------------------------------------------------------------
function nf_trunc($s, $max) {
    $s = trim((string)preg_replace('/\s+/u', ' ', (string)$s));
    if (mb_strlen($s) <= $max) { return $s; }
    $c = mb_substr($s, 0, $max);
    $p = mb_strrpos($c, ' ');
    if ($p !== false && $p > $max * 0.6) { $c = mb_substr($c, 0, $p); }
    return rtrim($c, " \t,;:.-") . "\u{2026}";
}

function nf_md($s) { return preg_replace('/([\\\\*_~`|>])/u', '\\\\$1', (string)$s); }

function nf_runtime($ticks) {
    $min = (int)round(((float)$ticks) / 10000000 / 60);
    if ($min <= 0) { return ''; }
    $h = intdiv($min, 60);
    $m = $min % 60;
    if (mt_lang_discord() === 'en') { return $h > 0 ? $h . ' h' . ($m > 0 ? ' ' . $m . ' min' : '') : $m . ' min'; }
    if ($h > 0) { return $h . ' óra' . ($m > 0 ? ' ' . $m . ' perc' : ''); }
    return $m . ' perc';
}

function nf_size($bytes) {
    $b = (float)$bytes;
    if ($b <= 0) { return ''; }
    if ($b >= 1073741824) { return number_format($b / 1073741824, 1, nf_dec(), '') . ' GB'; }
    return number_format($b / 1048576, 0, nf_dec(), '') . ' MB';
}

function nf_genres($list, $max = 4) {
    static $map = [
        'Action' => 'Akció', 'Adventure' => 'Kaland', 'Animation' => 'Animáció', 'Comedy' => 'Vígjáték',
        'Crime' => 'Krimi', 'Documentary' => 'Dokumentum', 'Drama' => 'Dráma', 'Family' => 'Családi',
        'Fantasy' => 'Fantasy', 'History' => 'Történelmi', 'Horror' => 'Horror', 'Music' => 'Zenei',
        'Musical' => 'Musical', 'Mystery' => 'Misztikus', 'Romance' => 'Romantikus',
        'Science Fiction' => 'Sci-fi', 'Sci-Fi & Fantasy' => 'Sci-fi és fantasy', 'TV Movie' => 'TV-film',
        'Thriller' => 'Thriller', 'War' => 'Háborús', 'Western' => 'Western', 'Action & Adventure' => 'Akció és kaland',
        'Kids' => 'Gyerek', 'News' => 'Hírek', 'Reality' => 'Valóságshow', 'Soap' => 'Szappanopera',
        'Talk' => 'Beszélgetős', 'War & Politics' => 'Háború és politika', 'Biography' => 'Életrajzi',
        'Sport' => 'Sport', 'Anime' => 'Anime',
    ];
    $out = [];
    $en = mt_lang_discord() === 'en';   // Jellyfin's genre names are English already
    foreach ((array)$list as $g) { $g = (string)$g; $out[] = $en ? $g : ($map[$g] ?? $g); }
    return implode(', ', array_slice($out, 0, $max));
}

function nf_cast($item) {
    $n = [];
    foreach ((array)($item['People'] ?? []) as $p) {
        if (($p['Type'] ?? '') === 'Actor' && !empty($p['Name'])) { $n[] = (string)$p['Name']; }
        if (count($n) >= 5) { break; }
    }
    return implode(', ', $n);
}

function nf_lang($code) {
    static $map = [
        'eng' => 'angol', 'hun' => 'magyar', 'ger' => 'német', 'deu' => 'német', 'fre' => 'francia', 'fra' => 'francia',
        'spa' => 'spanyol', 'ita' => 'olasz', 'jpn' => 'japán', 'kor' => 'koreai', 'chi' => 'kínai', 'zho' => 'kínai',
        'rus' => 'orosz', 'por' => 'portugál', 'pol' => 'lengyel', 'cze' => 'cseh', 'ces' => 'cseh', 'dut' => 'holland',
        'nld' => 'holland', 'swe' => 'svéd', 'tur' => 'török', 'hin' => 'hindi', 'dan' => 'dán', 'nor' => 'norvég',
        'fin' => 'finn', 'rum' => 'román', 'ron' => 'román', 'slo' => 'szlovák', 'slk' => 'szlovák', 'hrv' => 'horvát',
        'srp' => 'szerb', 'ukr' => 'ukrán', 'ara' => 'arab', 'heb' => 'héber', 'gre' => 'görög', 'ell' => 'görög',
        'tha' => 'thai', 'vie' => 'vietnami', 'bul' => 'bolgár', 'slv' => 'szlovén', 'bos' => 'bosnyák',
        'mac' => 'macedón', 'mkd' => 'macedón', 'alb' => 'albán', 'sqi' => 'albán', 'lit' => 'litván', 'lav' => 'lett',
        'est' => 'észt', 'ice' => 'izlandi', 'isl' => 'izlandi', 'nob' => 'norvég', 'nno' => 'norvég', 'per' => 'perzsa',
        'fas' => 'perzsa', 'ind' => 'indonéz', 'may' => 'maláj', 'msa' => 'maláj', 'cat' => 'katalán', 'baq' => 'baszk',
        'eus' => 'baszk', 'glg' => 'galego', 'afr' => 'afrikaans', 'ben' => 'bengáli', 'tam' => 'tamil', 'tel' => 'telugu',
        'fil' => 'filippínó', 'tgl' => 'filippínó', 'urd' => 'urdu',
    ];
    static $en = ['eng' => 'English', 'hun' => 'Hungarian', 'ger' => 'German', 'deu' => 'German', 'fre' => 'French', 'fra' => 'French',
        'spa' => 'Spanish', 'ita' => 'Italian', 'jpn' => 'Japanese', 'kor' => 'Korean', 'chi' => 'Chinese', 'zho' => 'Chinese',
        'rus' => 'Russian', 'por' => 'Portuguese', 'pol' => 'Polish', 'cze' => 'Czech', 'ces' => 'Czech', 'dut' => 'Dutch',
        'nld' => 'Dutch', 'swe' => 'Swedish', 'tur' => 'Turkish', 'hin' => 'Hindi', 'dan' => 'Danish', 'nor' => 'Norwegian',
        'fin' => 'Finnish', 'rum' => 'Romanian', 'ron' => 'Romanian', 'slo' => 'Slovak', 'slk' => 'Slovak', 'hrv' => 'Croatian',
        'srp' => 'Serbian', 'ukr' => 'Ukrainian', 'ara' => 'Arabic', 'heb' => 'Hebrew', 'gre' => 'Greek', 'ell' => 'Greek',
        'tha' => 'Thai', 'vie' => 'Vietnamese', 'bul' => 'Bulgarian', 'slv' => 'Slovenian', 'bos' => 'Bosnian',
        'mac' => 'Macedonian', 'mkd' => 'Macedonian', 'alb' => 'Albanian', 'sqi' => 'Albanian', 'lit' => 'Lithuanian', 'lav' => 'Latvian',
        'est' => 'Estonian', 'ice' => 'Icelandic', 'isl' => 'Icelandic', 'nob' => 'Norwegian', 'nno' => 'Norwegian', 'per' => 'Persian',
        'fas' => 'Persian', 'ind' => 'Indonesian', 'may' => 'Malay', 'msa' => 'Malay', 'cat' => 'Catalan', 'baq' => 'Basque',
        'eus' => 'Basque', 'glg' => 'Galician', 'afr' => 'Afrikaans', 'ben' => 'Bengali', 'tam' => 'Tamil', 'tel' => 'Telugu',
        'fil' => 'Filipino', 'tgl' => 'Filipino', 'urd' => 'Urdu'];
    $c = strtolower(trim((string)$code));
    if (mt_lang_discord() === 'en') { return ($c === '' || $c === 'und') ? 'unknown' : ($en[$c] ?? $c); }
    if ($c === '' || $c === 'und') { return 'ismeretlen'; }
    return $map[$c] ?? $c;
}

function nf_acodec($s) {
    $c = strtolower((string)($s['Codec'] ?? ''));
    $prof = (string)($s['Profile'] ?? '');
    switch ($c) {
        case 'ac3': return 'DD';
        case 'eac3': return 'DD+';
        case 'truehd': return 'TrueHD';
        case 'dts':
            if (stripos($prof, 'MA') !== false) { return 'DTS-HD MA'; }
            if (stripos($prof, 'HRA') !== false) { return 'DTS-HD HRA'; }
            if (stripos($prof, 'DTS:X') !== false || stripos($prof, 'X') === 0) { return 'DTS:X'; }
            return 'DTS';
        case 'aac': return 'AAC';
        case 'flac': return 'FLAC';
        case 'opus': return 'Opus';
        case 'mp3': return 'MP3';
        case '': return '';
    }
    return strpos($c, 'pcm') === 0 ? 'PCM' : strtoupper($c);
}

function nf_ch($n) {
    $m = [1 => '1.0', 2 => '2.0', 3 => '2.1', 4 => '4.0', 5 => '5.0', 6 => '5.1', 7 => '6.1', 8 => '7.1'];
    return $m[(int)$n] ?? '';
}

// "angol · DD+ 5.1 Atmos" lines plus "felirat: magyar (kényszerített), angol"
function nf_audio_sub($item) {
    $aud = [];
    $subs = [];
    foreach ((array)($item['MediaStreams'] ?? []) as $s) {
        $t = $s['Type'] ?? '';
        if ($t === 'Audio') {
            $atmos = stripos((string)($s['DisplayTitle'] ?? '') . ' ' . (string)($s['Profile'] ?? ''), 'atmos') !== false;
            $lang = nf_lang($s['Language'] ?? '');
            $tech = trim(nf_acodec($s) . ' ' . nf_ch($s['Channels'] ?? 0) . ($atmos ? ' Atmos' : ''));
            $line = $lang . ($tech !== '' ? ' · ' . $tech : '');
            if (!in_array($line, $aud, true)) { $aud[] = $line; }
        } elseif ($t === 'Subtitle') {
            // forced (foreign-parts-only) subtitles are not announced
            $hay = (string)($s['Title'] ?? '') . ' ' . (string)($s['DisplayTitle'] ?? '');
            if (!empty($s['IsForced']) || stripos($hay, 'forced') !== false || stripos($hay, 'kényszer') !== false) { continue; }
            $subs[nf_lang($s['Language'] ?? '')] = true;
        }
    }
    $lines = array_slice($aud, 0, 3);
    if ($subs) {
        $labels = array_keys($subs);
        // the message's language first, the rest in file order
        $hu = nf_lang(mt_lang_discord() === 'en' ? 'eng' : 'hun');   // the message's own language first
        usort($labels, function ($a, $b) use ($hu) { return (($a === $hu) ? 0 : 1) <=> (($b === $hu) ? 0 : 1); });
        $lines[] = nf_t('felirat: ', 'subtitles: ') . implode(', ', array_slice($labels, 0, 6));
    }
    return $lines ? implode("\n", $lines) : '';
}

// "2160p · HEVC · Dolby Vision · 12,4 GB"
function nf_quality($item, $size = null) {
    $v = null;
    foreach ((array)($item['MediaStreams'] ?? []) as $s) { if (($s['Type'] ?? '') === 'Video') { $v = $s; break; } }
    $parts = [];
    if ($v) {
        $w = (int)($v['Width'] ?? 0);
        $h = (int)($v['Height'] ?? 0);
        if ($w >= 3200 || $h >= 2000) { $parts[] = '2160p'; }
        elseif ($w >= 1800 || $h >= 1000) { $parts[] = '1080p'; }
        elseif ($w >= 1200 || $h >= 700) { $parts[] = '720p'; }
        elseif ($h > 0) { $parts[] = 'SD'; }
        $codec = strtolower((string)($v['Codec'] ?? ''));
        $cm = ['hevc' => 'HEVC', 'h264' => 'H.264', 'av1' => 'AV1', 'vp9' => 'VP9', 'mpeg2video' => 'MPEG-2'];
        if ($codec !== '') { $parts[] = $cm[$codec] ?? strtoupper($codec); }
        $r = (string)($v['VideoRangeType'] ?? '');
        if (stripos($r, 'DOVI') === 0) { $parts[] = 'Dolby Vision' . (stripos($r, 'HDR10') !== false ? ' / HDR10' : ''); }
        elseif ($r === 'HDR10Plus') { $parts[] = 'HDR10+'; }
        elseif ($r === 'HDR10') { $parts[] = 'HDR10'; }
        elseif ($r === 'HLG') { $parts[] = 'HLG'; }
    }
    if ($size === null) { $size = (float)($item['MediaSources'][0]['Size'] ?? 0); }
    $sz = nf_size($size);
    if ($sz !== '') { $parts[] = $sz; }
    return implode(' · ', $parts);
}

function nf_field($name, $value, $inline) {
    $value = trim((string)$value);
    if ($value === '') { return null; }
    return ['name' => $name, 'value' => mb_substr($value, 0, 1000), 'inline' => (bool)$inline];
}

// ---- cards ------------------------------------------------------------------------------------
function nf_build($cfg, $o) {
    $desc = '';
    // with an IMDb rating and the emojis set up (item 206): the first line of the card is "**Új film** <imdb><7,8>" and the title a
    // bold link under it, both in the description (Discord shows custom emojis only there, not in the author line or the title)
    $emo = (string)($o['emo'] ?? '');
    if ($emo !== '') {
        $tl = nf_md(str_replace(['[', ']'], ['(', ')'], mb_substr($o['title'], 0, 200)));
        $desc .= '**' . nf_md($o['author']) . '** ' . $emo . "\n" . ($o['url'] !== '' ? '**[' . $tl . '](' . $o['url'] . ')**' : '**' . $tl . '**') . "\n";
    }
    if ($o['orig'] !== '') { $desc .= '*' . nf_md($o['orig']) . "*\n"; }
    if ($o['overview'] !== '') { $desc .= nf_md(nf_trunc($o['overview'], 280)) . "\n"; }
    if ($o['url'] !== '') { $desc .= "\n[" . nf_t('Megnyitás a Jellyfinben', 'Open in Jellyfin') . "](" . $o['url'] . ')'; }
    $info = nf_info($cfg);
    $host = strtoupper((string)(gethostname() ?: 'SERVER'));
    $emb = [
        'author'      => ['name' => $o['author']],
        'title'       => mb_substr($o['title'], 0, 256),
        'description' => trim($desc),
        'color'       => 6967248,
        'fields'      => array_values(array_filter($o['fields'])),
        'footer'      => ['text' => $host . ($info['Version'] !== '' ? ' · Jellyfin ' . $info['Version'] : '')],
    ];
    if ($emo !== '') { unset($emb['author'], $emb['title']); }
    if ($o['ts'] > 0) { $emb['timestamp'] = gmdate('c', $o['ts']); }
    if ($o['url'] !== '' && $emo === '') { $emb['url'] = $o['url']; }   // the url belongs to the title, which the IMDb layout leaves out
    return ['payload' => ['username' => 'Streambox', 'embeds' => [$emb]], 'poster' => $o['poster'], 'backdrop' => $o['backdrop']];
}

function nf_card_movie($cfg, $m, $preview = false) {
    $name = (string)($m['Name'] ?? '?');
    $orig = (string)($m['OriginalTitle'] ?? '');
    if ($orig !== '' && mb_strtolower($orig) === mb_strtolower($name)) { $orig = ''; }
    $id = (string)$m['Id'];
    return nf_build($cfg, [
        'author'   => ($preview ? nf_t('ELŐNÉZET · ', 'PREVIEW · ') : '') . nf_t('Új film', 'New movie'),
        'title'    => $name . (!empty($m['ProductionYear']) ? ' (' . (int)$m['ProductionYear'] . ')' : ''),
        'orig'     => $orig,
        'overview' => (string)($m['Overview'] ?? ''),
        'url'      => nf_link($cfg, $id),
        'ts'       => nf_ts($m['DateCreated'] ?? ''),
        'fields'   => [
            nf_field(nf_t('Hossz', 'Length'), nf_runtime($m['RunTimeTicks'] ?? 0), true),
            nf_field(nf_t('Minőség', 'Quality'), nf_quality($m), true),
            nf_field(nf_t('Műfaj', 'Genre'), nf_genres($m['Genres'] ?? []), true),
            nf_field(nf_t('Hang · felirat', 'Audio · subtitles'), nf_audio_sub($m), false),
            nf_field(nf_t('Szereplők', 'Cast'), nf_cast($m), false),
        ],
        'poster'   => nf_image($cfg, $id, 'Primary', 400),
        'backdrop' => !empty($m['BackdropImageTags']) ? nf_imdb_badge(nf_image($cfg, $id, 'Backdrop', 1280), nf_imdb($cfg, $id, nf_tt($m))) : null,
        'emo'      => nf_imdb_emo($cfg, nf_imdb($cfg, $id, nf_tt($m))),
    ]);
}

// "S01E01 – S01E08", or a list when the episodes are not consecutive
function nf_ep_range($eps) {
    $codes = [];
    $nums = [];
    foreach ($eps as $e) {
        $s = (int)($e['ParentIndexNumber'] ?? 0);
        $n = (int)($e['IndexNumber'] ?? 0);
        $codes[] = [$s, $n];
        $nums[] = $n;
    }
    usort($codes, function ($a, $b) { return [$a[0], $a[1]] <=> [$b[0], $b[1]]; });
    $fmt = function ($c) { return sprintf('S%02dE%02d', $c[0], $c[1]); };
    if (count($codes) === 1) { return $fmt($codes[0]); }
    $contig = true;
    for ($i = 1; $i < count($codes); $i++) {
        if ($codes[$i][0] !== $codes[$i - 1][0] || $codes[$i][1] !== $codes[$i - 1][1] + 1) { $contig = false; break; }
    }
    if ($contig) { return $fmt($codes[0]) . ' – ' . $fmt($codes[count($codes) - 1]); }
    $list = array_map($fmt, array_slice($codes, 0, 8));
    return implode(', ', $list) . (count($codes) > 8 ? ', …' : '');
}

// $eps: the new episodes of one season (full items, with streams)
function nf_card_season($cfg, $series, $season, $eps, $preview = false) {
    usort($eps, function ($a, $b) {
        return [(int)($a['ParentIndexNumber'] ?? 0), (int)($a['IndexNumber'] ?? 0)] <=> [(int)($b['ParentIndexNumber'] ?? 0), (int)($b['IndexNumber'] ?? 0)];
    });
    $first = $eps[0];
    $sn = (int)($first['ParentIndexNumber'] ?? 0);
    $name = (string)($series['Name'] ?? ($first['SeriesName'] ?? '?'));
    $orig = (string)($series['OriginalTitle'] ?? '');
    if ($orig !== '' && mb_strtolower($orig) === mb_strtolower($name)) { $orig = ''; }
    $sid = (string)($series['Id'] ?? ($first['SeriesId'] ?? ''));
    $seasonId = (string)($season['Id'] ?? '');

    $hasFirst = false;
    $total = 0.0;
    $ts = 0;
    foreach ($eps as $e) {
        if ((int)($e['IndexNumber'] ?? 0) === 1) { $hasFirst = true; }
        $total += (float)($e['MediaSources'][0]['Size'] ?? 0);
        $ts = max($ts, nf_ts($e['DateCreated'] ?? ''));
    }
    $count = count($eps);
    $label = $hasFirst ? nf_t('Új évad', 'New season') : nf_t('Új epizódok', 'New episodes');
    $seasonTxt = $sn === 0 ? nf_t('Különlegességek', 'Specials') : nf_t($sn . '. évad', 'Season ' . $sn);

    $overview = trim((string)($season['Overview'] ?? ''));
    if ($overview === '') { $overview = (string)($series['Overview'] ?? ''); }

    $posterId = ($season && !empty($season['ImageTags']['Primary'])) ? $seasonId : $sid;
    $rt = nf_runtime($first['RunTimeTicks'] ?? 0);
    $epTxt = $count . nf_t(' új epizód: ', $count === 1 ? ' new episode: ' : ' new episodes: ') . nf_ep_range($eps);
    $sz = nf_size($total);

    return nf_build($cfg, [
        'author'   => ($preview ? nf_t('ELŐNÉZET · ', 'PREVIEW · ') : '') . $label,
        'title'    => $name . (!empty($series['ProductionYear']) ? ' (' . (int)$series['ProductionYear'] . ')' : '') . ' · ' . $seasonTxt,
        'orig'     => $orig,
        'overview' => $overview,
        'url'      => nf_link($cfg, $seasonId !== '' ? $seasonId : $sid),
        'ts'       => $ts,
        'fields'   => [
            nf_field(nf_t('Epizódok', 'Episodes'), $epTxt, false),
            nf_field(nf_t('Hossz', 'Length'), $rt !== '' ? nf_t('epizódonként kb. ', 'about ') . $rt . nf_t('', ' per episode') : '', true),
            nf_field(nf_t('Minőség', 'Quality'), nf_quality($first, 0) . ($sz !== '' ? nf_t(' · összesen ', ' · in all ') . $sz : ''), true),
            nf_field(nf_t('Műfaj', 'Genre'), nf_genres($series['Genres'] ?? []), true),
            nf_field(nf_t('Hang · felirat', 'Audio · subtitles'), nf_audio_sub($first), false),
            nf_field(nf_t('Szereplők', 'Cast'), nf_cast($series), false),
        ],
        'poster'   => $posterId !== '' ? nf_image($cfg, $posterId, 'Primary', 400) : null,
        'backdrop' => ($sid !== '' && !empty($series['BackdropImageTags'])) ? nf_imdb_badge(nf_image($cfg, $sid, 'Backdrop', 1280), nf_imdb($cfg, $sid, nf_tt($series))) : null,
        'emo'      => nf_imdb_emo($cfg, nf_imdb($cfg, $sid, nf_tt($series))),
    ]);
}

// ---- weekly summary ---------------------------------------------------------------------------
// Use the server's time zone (Settings, Date and Time) for "Friday 18:00".
function nf_tz() {
    $v = @parse_ini_file('/var/local/emhttp/var.ini');
    $tz = is_array($v) ? (string)($v['timeZone'] ?? '') : '';
    if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) { date_default_timezone_set($tz); }
}

function nf_hu_date($ts) {
    if (mt_lang_discord() === 'en') { return date('M j', $ts); }
    static $m = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];
    return $m[(int)date('n', $ts) - 1] . ' ' . (int)date('j', $ts) . '.';
}

// "2160p DV", "1080p", "2160p HDR"
function nf_res_short($item) {
    $parts = explode(' · ', nf_quality($item, 0));
    $out = [];
    if ($parts[0] !== '') { $out[] = $parts[0]; }
    foreach ($parts as $p) {
        if (strpos($p, 'Dolby Vision') === 0) { $out[] = 'DV'; break; }
        if (strpos($p, 'HDR') === 0 || $p === 'HLG') { $out[] = 'HDR'; break; }
    }
    return implode(' ', $out);
}

// ---- IMDb (item 206) -----------------------------------------------------------------------------
// The rating comes from imdb.json, which the Jellyfin extras write next to week.js (jx_lib.php: Jellyfin id -> [rating x 10,
// votes, tt id], from IMDb's public daily file). Off when the extras are off or the folder is not set: then no IMDb anywhere.
// A new title is not in imdb.json yet (its id list is refreshed every 30 minutes, the card goes out about 5 minutes after the
// title arrives): then the rating is read from IMDb's daily file by the title's own IMDb id (ProviderIds), $tt.
function nf_imdb_tt($tt) {
    static $cache = [];
    if (!preg_match('/^tt\d{5,10}$/', (string)$tt)) { return 0; }
    if (array_key_exists($tt, $cache)) { return $cache[$tt]; }
    $cache[$tt] = 0;
    $fh = @gzopen((getenv('SB_JX_TMP') ?: '/tmp') . '/streambox_imdb_ratings.tsv.gz', 'r');
    if (!$fh) { return 0; }
    $pre = $tt . "\t";
    while (($l = gzgets($fh, 256)) !== false) {
        if (strncmp($l, $pre, strlen($pre)) !== 0) { continue; }
        $f = explode("\t", rtrim($l, "\r\n"));
        if (count($f) >= 2 && is_numeric($f[1])) { $cache[$tt] = (int)round((float)$f[1] * 10); }
        break;
    }
    gzclose($fh);
    return $cache[$tt];
}

function nf_tt($item) { $p = (array)($item['ProviderIds'] ?? []); return (string)($p['Imdb'] ?? ($p['IMDB'] ?? '')); }

function nf_imdb($cfg, $id, $tt = '') {
    static $r = null;
    if ($r === null) {
        $r = [];
        $dir = rtrim(trim((string)($cfg['wk_web_dir'] ?? '')), '/');
        $f = $dir . '/imdb.json';
        if ($dir !== '' && (string)($cfg['jx_on'] ?? '1') === '1' && is_file($f)) {
            $j = json_decode((string)@file_get_contents($f), true);
            if (is_array($j['r'] ?? null)) { $r = $j['r']; }
        }
    }
    $x = $r[(string)$id] ?? null;
    if (is_array($x) && (int)($x[0] ?? 0) > 0) { return (int)$x[0]; }   // rating x 10
    // not (yet) in imdb.json: by the IMDb id, only while the IMDb part of the extras is on
    return (string)($cfg['jx_on'] ?? '1') === '1' ? nf_imdb_tt($tt) : 0;
}

// The owner's IMDb emojis on his Discord server, setting dc_imdb: "imdb:123,imdb51:456,..." (name:id)
function nf_imdb_emojis($cfg) {
    static $m = null;
    if ($m === null) {
        $m = [];
        foreach (explode(',', (string)($cfg['dc_imdb'] ?? '')) as $p) {
            if (preg_match('/^(imdb(?:[5-8][0-9])?):(\d{15,25})$/', trim($p), $x)) { $m[$x[1]] = $x[2]; }
        }
    }
    return $m;
}

// "<:imdb:id><:imdb78:id>" for 5,1 .. 8,9, else "<:imdb:id> **9,2**"; '' when the logo emoji is not set or there is no rating
function nf_imdb_emo($cfg, $r10) {
    $m = nf_imdb_emojis($cfg);
    if ($r10 <= 0 || !isset($m['imdb'])) { return ''; }
    $logo = '<:imdb:' . $m['imdb'] . '>';
    $k = 'imdb' . $r10;
    if ($r10 >= 51 && $r10 <= 89 && isset($m[$k])) { return $logo . '<:' . $k . ':' . $m[$k] . '>'; }
    return $logo . ' **' . number_format($r10 / 10, 1, nf_dec(), '') . '**';
}

// The weekly list: the emojis, or plain "IMDb 7,8" when the emojis are not set up
function nf_imdb_txt($cfg, $id, $tt = '') {
    $r10 = nf_imdb($cfg, $id, $tt);
    if ($r10 <= 0) { return ''; }
    $e = nf_imdb_emo($cfg, $r10);
    return $e !== '' ? $e : 'IMDb ' . number_format($r10 / 10, 1, nf_dec(), '');
}

// The badge in the top-left corner of the backdrop (JPEG in, JPEG out): yellow "IMDb", then the value in white on a dark pill.
// Drawn from pre-rendered glyphs (nf_imdb_glyphs.php), so only GD is needed; any failure returns the picture unchanged.
function nf_imdb_badge($jpg, $r10) {
    if ($jpg === null || $r10 <= 0 || !function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) { return $jpg; }
    $G = @include __DIR__ . '/nf_imdb_glyphs.php';
    $src = @imagecreatefromstring($jpg);
    if (!is_array($G) || !$src) { return $jpg; }
    $w = imagesx($src); $h = imagesy($src);
    $im = imagecreatetruecolor($w, $h);
    imagecopy($im, $src, 0, 0, 0, 0, $w, $h);
    imagealphablending($im, true);
    $k = 1.4 * $w / 1280 / $G['u'];                    // glyphs are drawn for a 1280 px picture
    $u = 1.4 * $w / 1280;
    $H = (int)round(54 * $u); $pad = (int)round(28 * $u); $r = max(1, (int)round(7 * $u));
    $num = number_format($r10 / 10, 1, nf_dec(), '');
    $gw = function ($t) use ($G, $k) { $s = 0; foreach (preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) as $c) { $s += (int)round(($G['g'][$c][0] ?? 0) * $k); } return $s; };
    $logoW = (int)round($G['g']['IMDb'][0] * $k);
    $yw = (int)round(18 * $u) + $logoW;
    $tot = $yw + (int)round(16 * $u) + $gw($num) + (int)round(16 * $u);
    $x = $pad; $y = $pad;
    $rr = function ($x1, $y1, $x2, $y2, $col) use ($im, $r) {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $col);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $col);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as $c) { imagefilledellipse($im, $c[0], $c[1], 2 * $r, 2 * $r, $col); }
    };
    $rr($x, $y, $x + $tot, $y + $H, imagecolorallocatealpha($im, 12, 12, 12, 30));
    $yel = imagecolorallocate($im, 245, 197, 24);
    $rr($x, $y, $x + $yw, $y + $H, $yel);
    imagefilledrectangle($im, $x + $yw - $r, $y, $x + $yw, $y + $H, $yel);
    $lh = (int)round($G['lh'] * $k);
    $top = $y + (int)round(($H - $lh) / 2);
    $put = function ($c, $px) use ($im, $G, $k, $lh, $top) {
        $g = @imagecreatefromstring(base64_decode($G['g'][$c][1]));
        if (!$g) { return 0; }
        $gw = (int)round($G['g'][$c][0] * $k);
        imagecopyresampled($im, $g, $px, $top, 0, 0, $gw, $lh, imagesx($g), imagesy($g));
        return $gw;
    };
    $put('IMDb', $x + (int)round(9 * $u));
    $px = $x + $yw + (int)round(16 * $u);
    foreach (preg_split('//u', $num, -1, PREG_SPLIT_NO_EMPTY) as $c) { $px += $put($c, $px); }
    ob_start(); imagejpeg($im, null, 90); $out = ob_get_clean();
    return strlen($out) > 500 ? $out : $jpg;
}

function nf_title_link($cfg, $name, $id) {
    $n = nf_md(str_replace(['[', ']'], ['(', ')'], (string)$name));
    $url = nf_link($cfg, $id);
    return $url !== '' ? '**[' . $n . '](' . $url . ')**' : '**' . $n . '**';
}

function nf_join_lines($lines, $budget) {
    $out = '';
    $n = 0;
    foreach ($lines as $l) {
        if (mb_strlen($out) + mb_strlen($l) + 40 > $budget) { return rtrim($out) . "\n…" . nf_t('és még ' . (count($lines) - $n) . ' további', 'and ' . (count($lines) - $n) . ' more'); }
        $out .= $l . "\n";
        $n++;
    }
    return rtrim($out);
}

// Message payload for everything added since $from; null = nothing new, false = Jellyfin could not be read
function nf_weekly($cfg, $from, $now, $preview = false) {
    $md = nf_json($cfg, '/Items?IncludeItemTypes=Movie&Recursive=true&SortBy=DateCreated&SortOrder=Descending&Limit=100&Fields=' . NF_FIELDS);
    $ed = nf_json($cfg, '/Items?IncludeItemTypes=Episode&Recursive=true&SortBy=DateCreated&SortOrder=Descending&Limit=600&Fields=DateCreated');
    if ($md === null && $ed === null) { return false; }

    $mlines = [];
    foreach ((array)($md['Items'] ?? []) as $m) {
        if (nf_ts($m['DateCreated'] ?? '') < $from) { continue; }
        $line = nf_title_link($cfg, $m['Name'] ?? '?', (string)($m['Id'] ?? ''));
        if (!empty($m['ProductionYear'])) { $line .= ' (' . (int)$m['ProductionYear'] . ')'; }
        $bits = array_filter([nf_runtime($m['RunTimeTicks'] ?? 0), nf_res_short($m), nf_genres($m['Genres'] ?? [], 3), nf_imdb_txt($cfg, (string)($m['Id'] ?? ''), nf_tt($m))]);
        $mlines[] = $line . ($bits ? ' · ' . implode(' · ', $bits) : '');
    }

    $groups = [];
    foreach ((array)($ed['Items'] ?? []) as $e) {
        $ts = nf_ts($e['DateCreated'] ?? '');
        if ($ts < $from || empty($e['SeriesId'])) { continue; }
        $k = (string)$e['SeriesId'] . '|' . (int)($e['ParentIndexNumber'] ?? 0);
        if (!isset($groups[$k])) { $groups[$k] = ['eps' => [], 'ts' => 0, 'sid' => (string)$e['SeriesId'], 'name' => (string)($e['SeriesName'] ?? '?')]; }
        $groups[$k]['eps'][] = $e;
        $groups[$k]['ts'] = max($groups[$k]['ts'], $ts);
    }
    uasort($groups, function ($a, $b) { return $b['ts'] <=> $a['ts']; });
    $slines = [];
    $cache = [];
    foreach (array_slice($groups, 0, 25) as $g) {
        if (!array_key_exists($g['sid'], $cache)) { $cache[$g['sid']] = nf_item($cfg, $g['sid']); }
        $ser = $cache[$g['sid']] ?: [];
        $sn = (int)($g['eps'][0]['ParentIndexNumber'] ?? 0);
        $line = nf_title_link($cfg, $ser['Name'] ?? $g['name'], $g['sid']);
        if (!empty($ser['ProductionYear'])) { $line .= ' (' . (int)$ser['ProductionYear'] . ')'; }
        $line .= ' · ' . ($sn === 0 ? nf_t('különlegességek', 'specials') : nf_t($sn . '. évad', 'season ' . $sn)) . ' · ' . count($g['eps']) . nf_t(' új epizód (', count($g['eps']) === 1 ? ' new episode (' : ' new episodes (') . nf_ep_range($g['eps']) . ')';
        $bits = array_filter([nf_genres($ser['Genres'] ?? [], 3), nf_imdb_txt($cfg, $g['sid'], nf_tt($ser))]);
        $slines[] = $line . ($bits ? ' · ' . implode(' · ', $bits) : '');
    }

    $embeds = [];
    if ($mlines) { $embeds[] = ['title' => '🎬 ' . nf_t('Új filmek', 'New movies') . ' (' . count($mlines) . ')', 'description' => nf_join_lines($mlines, 2800), 'color' => 6967248]; }
    if ($slines) { $embeds[] = ['title' => '📺 ' . nf_t('Új sorozatok és évadok', 'New series and seasons') . ' (' . count($slines) . ')', 'description' => nf_join_lines($slines, 2800), 'color' => 6967248]; }
    if (!$embeds) { return null; }
    $info = nf_info($cfg);
    $host = strtoupper((string)(gethostname() ?: 'SERVER'));
    $embeds[count($embeds) - 1]['footer'] = ['text' => $host . ' · ' . nf_hu_date($from) . ' – ' . nf_hu_date($now)];
    return [
        'username' => 'Streambox',
        'content'  => ($preview ? nf_t('**ELŐNÉZET** · ', '**PREVIEW** · ') : '') . nf_t('🍿 **Hétvégi műsor** – ezek érkeztek a héten, jó szórakozást!', '🍿 **Weekend lineup** – this came in this week, enjoy!'),
        'embeds'   => $embeds,
    ];
}

// ---- Discord ----------------------------------------------------------------------------------
// Returns ['ok'|'retry'|'fail', message]
function nf_send($hook, $payload, $poster = null, $backdrop = null, $attempt = 0) {
    $payload['allowed_mentions'] = ['parse' => []];
    $tmp = [];
    $files = [];
    if ($poster !== null && isset($payload['embeds'][0])) {
        $payload['embeds'][0]['thumbnail'] = ['url' => 'attachment://poster.jpg'];
        $files['poster.jpg'] = $poster;
    }
    if ($backdrop !== null && isset($payload['embeds'][0])) {
        $payload['embeds'][0]['image'] = ['url' => 'attachment://backdrop.jpg'];
        $files['backdrop.jpg'] = $backdrop;
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $ch = curl_init($hook);
    $opt = [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 40];
    if ($files) {
        $fields = ['payload_json' => $json];
        $i = 0;
        foreach ($files as $fname => $data) {
            $p = tempnam('/tmp', 'sbn');
            file_put_contents($p, $data);
            $tmp[] = $p;
            $fields['files[' . $i . ']'] = new CURLFile($p, 'image/jpeg', $fname);
            $i++;
        }
        $opt[CURLOPT_POSTFIELDS] = $fields;
    } else {
        $opt[CURLOPT_POSTFIELDS] = $json;
        $opt[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
    }
    curl_setopt_array($ch, $opt);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_errno($ch);
    curl_close($ch);
    foreach ($tmp as $p) { @unlink($p); }

    if ($err) { return ['retry', 'network error ' . $err]; }
    if ($code === 200 || $code === 204) { return ['ok', '']; }
    if ($code === 429) {
        $d = json_decode((string)$body, true);
        $wait = is_array($d) && isset($d['retry_after']) ? (float)$d['retry_after'] : 2.0;
        if ($attempt < 1 && $wait <= 5.0) {
            usleep((int)(($wait + 0.3) * 1000000));
            return nf_send($hook, $payload, $poster, $backdrop, $attempt + 1);
        }
        return ['retry', 'rate limited'];
    }
    if ($code >= 500 || $code === 0) { return ['retry', 'Discord HTTP ' . $code]; }
    $d = json_decode((string)$body, true);
    return ['fail', 'Discord HTTP ' . $code . (is_array($d) && !empty($d['message']) ? ' (' . $d['message'] . ')' : '')];
}
