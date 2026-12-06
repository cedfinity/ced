<?php
function icon(string $t, string $c = 'w-4 h-4'): string {
    $c = htmlspecialchars($c);
    $paths = [
        'sprout' => '<path d="M7 20h10"/><path d="M10 20c5.5-2.5.8-6.4 3-10"/><path d="M9.5 9.4c1.1.8 1.8 2.2 2.3 3.7-2 .4-3.5.4-4.8-.3-1.2-.6-2.3-1.9-3-4.2 2.8-.5 4.4 0 5.5.8z"/><path d="M14.1 6a7 7 0 0 0-1.1 4c1.9-.1 3.3-.6 4.3-1.4 1-1 1.6-2.3 1.7-4.6-2.7.1-4 1-4.9 2z"/>',
        'basket' => '<path d="m15 11-1 9"/><path d="m9 11 1 9"/><path d="M4.5 16.5 3 10h18l-1.5 6.5a2 2 0 0 1-2 1.5h-11a2 2 0 0 1-2-1.5Z"/><path d="m7 10 4-6 4 6"/>',
        'tractor' => '<path d="M3 4h9l1 7h5a2 2 0 0 1 2 2v3h-2"/><circle cx="7" cy="17" r="3"/><circle cx="17" cy="17" r="2"/><path d="M10 17h5"/><path d="M6 4v10"/>',
        'receipt' => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/>',
        'pin' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        'refresh' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'star' => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        'camera' => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'chat' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
    ];
    $fill = $t === 'star' ? 'currentColor' : 'none';
    $d = $paths[$t] ?? '<circle cx="12" cy="12" r="8"/>';
    return "<svg class=\"{$c}\" viewBox=\"0 0 24 24\" fill=\"{$fill}\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\">{$d}</svg>";
}

function stars(float $r, string $s = 'w-3.5 h-3.5'): string {
    $full = (int)round(min(5, max(0, $r)));
    $h = '<span class="inline-flex items-center gap-0.5">';
    for ($i = 1; $i <= 5; $i++) $h .= icon('star', ($i <= $full ? 'text-amber-400 ' : 'text-stone-300 ') . $s);
    return $h . '</span>';
}

function freshnessBadge(?string $harvestDate, int $shelfDays = 4): array {
    if (!$harvestDate) return ['Fresh Highland Batch', 'bg-emerald-50 text-emerald-900 border-emerald-200'];
    $diff = (int)(new DateTimeImmutable('today'))->diff(new DateTimeImmutable($harvestDate))->format('%r%a');
    if ($diff > 0) return ["Pre-Order · Harvest " . (new DateTimeImmutable($harvestDate))->format('M j'), 'bg-sky-50 text-sky-900 border-sky-200'];
    $age = abs($diff);
    if ($age === 0) return ["Harvested Today · Best {$shelfDays}d", 'bg-emerald-100 text-emerald-950 border-emerald-300'];
    if ($age === 1) return ["Harvested Yesterday · Best {$shelfDays}d", 'bg-teal-50 text-teal-900 border-teal-200'];
    return ["Harvested {$age}d ago · Best {$shelfDays}d", 'bg-amber-50 text-amber-900 border-amber-200'];
}

function saveReviewImg(?array $f): ?string {
    if (empty($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($f['error'] ?? 0) !== UPLOAD_ERR_OK || ($f['size'] ?? 0) > 5 * 1024 * 1024) throw new Exception("Image must be under 5MB.");
    $ext = match (@getimagesize($f['tmp_name'])['mime'] ?? '') {
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', default => ''
    };
    if (!$ext) throw new Exception("Use JPG, PNG, WEBP, or GIF.");
    $dir = __DIR__ . '/uploads/reviews';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) throw new Exception("Upload folder error.");
    $name = 'rev_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new Exception("Failed saving image.");
    return "uploads/reviews/$name";
}