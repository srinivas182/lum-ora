<?php

declare(strict_types=1);

namespace App\Domain\Learners;

use App\Support\SimplePdf;

/**
 * Readable PDF of a learner's data export (POPIA access request), next to the
 * JSON file. Same content, laid out for a parent to read.
 */
final class DataExportPdf
{
    /** @param  array<string, mixed>  $data */
    public function render(array $data): string
    {
        $profile = (array) ($data['profile'] ?? []);
        $pdf = new SimplePdf('Lumora data export');
        $pdf->band(90, 'FF8A65');
        $pdf->at(50, SimplePdf::HEIGHT - 52, 'Lumora', 26, true, 'FFFFFF');
        $pdf->at(50, SimplePdf::HEIGHT - 72, 'Your child\'s data', 10, false, 'FFFFFF');
        $pdf->moveTo(SimplePdf::HEIGHT - 120);

        $pdf->text((string) ($data['about'] ?? ''), 9, false, 50, '6B6B7B');
        $pdf->text('Generated '.(string) ($data['generated_at'] ?? ''), 9, false, 50, '6B6B7B');
        $pdf->space(10);

        $this->heading($pdf, 'Profile');
        foreach ([
            'First name' => $profile['first_name'] ?? '',
            'Display name' => $profile['display_name'] ?? '',
            'Date of birth' => $profile['date_of_birth'] ?? '',
            'World' => data_get($profile, 'age_world.band', ''),
            'Grade' => data_get($profile, 'grade.name', 'Not set'),
            'Home language' => $profile['home_language'] ?? '',
            'Province' => $profile['province'] ?? '',
            'Own login' => ! empty($profile['has_own_login']) ? 'Yes' : 'No',
            'Profile created' => $profile['created_at'] ?? '',
        ] as $label => $value) {
            $pdf->row([[50, $label, true], [200, (string) $value]]);
        }

        $this->heading($pdf, 'Consent (current)');
        foreach ((array) ($data['consent_current'] ?? []) as $item) {
            $pdf->row([[50, (string) data_get($item, 'label', data_get($item, 'purpose', '')), true], [380, data_get($item, 'granted') ? 'Given' : 'Not given']]);
        }

        $this->heading($pdf, 'Consent history');
        foreach ((array) ($data['consent_history'] ?? []) as $item) {
            $pdf->text(sprintf('%s · %s · %s (%s)', (string) data_get($item, 'recorded_at', ''), (string) data_get($item, 'purpose', ''), data_get($item, 'granted') ? 'given' : 'withdrawn', (string) data_get($item, 'channel', '')), 9);
        }

        if (! empty($data['avatar_items'])) {
            $this->heading($pdf, 'Avatar items earned');
            foreach ((array) $data['avatar_items'] as $item) {
                $pdf->text(sprintf('%s · %s (%s)', (string) data_get($item, 'earned_at', ''), (string) data_get($item, 'name', ''), (string) data_get($item, 'source', '')), 9);
            }
        }

        if (! empty($data['subscriptions'])) {
            $this->heading($pdf, 'Plans and payments');
            foreach ((array) $data['subscriptions'] as $s) {
                $pdf->text(sprintf('%s · %s · %s', (string) data_get($s, 'plan', ''), (string) data_get($s, 'source', ''), (string) data_get($s, 'status', '')), 9, true);
                foreach ((array) data_get($s, 'payments', []) as $p) {
                    $pdf->text(sprintf('  %s · %s · %s', (string) data_get($p, 'paid_at', ''), (string) data_get($p, 'receipt_number', ''), (string) data_get($p, 'amount', '')), 9);
                }
            }
        }

        $this->heading($pdf, 'Activity log');
        foreach ((array) ($data['activity'] ?? []) as $a) {
            $pdf->text(sprintf('%s · %s', (string) data_get($a, 'when', ''), (string) data_get($a, 'what', '')), 9);
        }

        return $pdf->output();
    }

    private function heading(SimplePdf $pdf, string $title): void
    {
        $pdf->space(10);
        $pdf->text($title, 13, true);
        $pdf->rule();
    }
}
