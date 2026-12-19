<?php

use App\Domain\Notifications\WebPush;

it('matches the RFC 8291 test vector byte for byte', function () {
    $as = WebPush::privateKeyFromRaw(WebPush::unb64('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'));
    $body = WebPush::encrypt('When I grow up, I want to be a watermelon', 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4', 'BTBZMqHH6r4Tts7J_aSIgg', $as, WebPush::unb64('DGv6ra1nlYgDCS1FRnbzlw'));
    expect(WebPush::b64($body))->toBe('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN');
});

it('round-trips a message and signs VAPID headers for the push service origin', function () {
    $ua = WebPush::newKey();
    $auth = random_bytes(16);
    $body = WebPush::encrypt('{"title":"Hi"}', WebPush::b64(WebPush::rawPublic($ua)), WebPush::b64($auth));
    expect(WebPush::decrypt($body, $ua, $auth))->toBe('{"title":"Hi"}');

    $keys = WebPush::generateVapidKeys();
    $header = WebPush::vapidHeader('https://fcm.googleapis.com/fcm/send/abc', $keys['public_key'], $keys['private_key'], 'mailto:hq@lumora.co.za');
    preg_match('/t=([^,]+), k=(.+)$/', $header, $m);
    $claims = json_decode(WebPush::unb64(explode('.', $m[1])[1]), true);
    expect($claims['aud'])->toBe('https://fcm.googleapis.com')->and($m[2])->toBe($keys['public_key'])->and(strlen(WebPush::unb64($keys['public_key'])))->toBe(65);
});
