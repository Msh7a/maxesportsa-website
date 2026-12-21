<?php
// TEAM MAX partnership form -> marketing@maxesportsa.com (no keys or passwords needed)
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function out(int $code, array $data): void { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['ok' => false]);

// same-site requests only
$host = strtolower(preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? ''));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
  $oh = strtolower(preg_replace('/^www\./', '', (string)parse_url($origin, PHP_URL_HOST)));
  if ($oh !== $host) out(403, ['ok' => false]);
}

// bots fill the hidden field
if (trim((string)($_POST['website'] ?? '')) !== '') out(200, ['ok' => true]);

// simple rate limit: 5 requests per IP per hour
$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
$rl = sys_get_temp_dir() . '/maxform_' . hash('sha256', $ip);
$now = time();
$hits = is_file($rl) ? array_values(array_filter(explode(',', (string)@file_get_contents($rl)), fn($t) => $t !== '' && $now - (int)$t < 3600)) : [];
if (count($hits) >= 5) out(429, ['ok' => false, 'error' => 'rate']);
$hits[] = (string)$now;
@file_put_contents($rl, implode(',', $hits), LOCK_EX);

function field(string $k, int $max): string {
  $v = str_replace(["\0", "\r"], '', trim((string)($_POST[$k] ?? '')));
  return mb_substr($v, 0, $max, 'UTF-8');
}
$name = field('name', 100); $org = field('org', 120); $contact = field('contact', 120);
$type = field('type', 60); $creator = field('creator', 100); $msg = field('msg', 3000);
$types = ['رعاية', 'تعاون مع صانع محتوى', 'إنتاج مع ماكس برودكشن', 'فعالية أو مبادرة', 'مذكرات التفاهم أو التعاون', 'أخرى'];
if (!in_array($type, $types, true)) $type = 'أخرى';
if ($type !== 'تعاون مع صانع محتوى') $creator = '';

$isEmail = filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
// Saudi mobile (05 / 9665 / +9665 / 009665) or an international number with + or 00 (9-15 digits)
$phone = preg_replace('/[\s().-]/', '', $contact);
$isPhone = preg_match('/^(?:0|(?:\+|00)?966)5\d{8}$/', $phone) === 1 || preg_match('/^(?:\+|00)(?!966)[1-9]\d{8,14}$/', $phone) === 1;
if (mb_strlen($name, 'UTF-8') < 2 || (!$isEmail && !$isPhone)) out(422, ['ok' => false, 'error' => 'invalid']);

$line = fn(string $s): string => preg_replace('/[\r\n]+/', ' ', $s);
$to = 'marketing@maxesportsa.com';
$subject = '=?UTF-8?B?' . base64_encode('طلب شراكة: ' . $line($type) . ' — ' . $line($org !== '' ? $org : $name)) . '?=';
$body = "طلب شراكة جديد من موقع maxesportsa.com\n\n"
      . "الاسم: {$name}\nالجهة: " . ($org !== '' ? $org : '-') . "\nالتواصل: {$contact}\nنوع الشراكة: {$type}\n"
      . ($creator !== '' ? 'صانع المحتوى المطلوب: ' . $line($creator) . "\n" : '') . "\n"
      . ($msg !== '' ? $msg : '(بدون تفاصيل)') . "\n";
$headers = "From: TEAM MAX Website <info@maxesportsa.com>\r\n"
         . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
if ($isEmail) $headers .= 'Reply-To: ' . $contact . "\r\n";

$sent = @mail($to, $subject, $body, $headers, '-finfo@maxesportsa.com');
out($sent ? 200 : 500, ['ok' => $sent]);
