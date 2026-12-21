<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Cv\DigitalCv;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/** Public CV share links (Sprint 16A): expire, can be revoked, never indexed. */
final class CvShareController extends Controller
{
    public function __construct(private readonly DigitalCv $cv) {}

    public function show(string $token): Response
    {
        $learner = $this->cv->resolve($token) ?? abort(404);

        return response(view('cv.document', ['cv' => $this->cv->document($learner), 'print' => false, 'pdfUrl' => url("/cv/{$token}/pdf")])->render(), 200, $this->headers());
    }

    public function pdf(string $token): Response
    {
        $learner = $this->cv->resolve($token) ?? abort(404);

        return response($this->cv->pdf($learner), 200, $this->headers() + ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$this->cv->filename($learner).'"']);
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer'];
    }
}
