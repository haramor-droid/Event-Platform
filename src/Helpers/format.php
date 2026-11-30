<?php
// 22 Nov 2026

function fmt_date(string $dt): string {
    return (new DateTimeImmutable($dt))->format('j M Y');

}
// 7:00 PM

function fmt_time(string $dt): string {
    return (new DateTimeImmutable($dt))-> format('g:i A');
}

// in the future ,just now, 2 min ago , 3 hours ago, 4 days ago
function time_ago(string $dt): string {
 $diff = time() - (new DateTimeImmutable($dt))-> getTimestamp();
 // for any future events
 if ($diff < 0) return 'in the future'; 
 if ($diff < 60)   return 'just now';
 if ($diff <3600) return intdiv($diff, 60) . 'min ago';
 if($diff < 86400){$h = intdiv($diff, 3600);
 return $h .  ($h === 1 ? 'hour ago': 'hours agp');}
 $d = intdiv($diff, 86400);
 return $d . ($d === 1 ? 'day ago': 'days ago');
}

















?>