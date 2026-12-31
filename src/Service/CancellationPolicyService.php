<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;

/**
 * Berechnet Stornogebühren und -fristen anhand der konfigurierbaren
 * Staffel (Setting CANCELLATION_POLICY).
 *
 * Tiers: [{"daysBefore":30,"percent":30},...] – ab X Tagen vor Anreise
 * fällt Y Prozent an; vor dem frühesten Tier ist die Stornierung kostenlos.
 */
class CancellationPolicyService
{
    public function __construct(
        private readonly SettingsService $settingsService,
    ) {}

    /**
     * @return array<int, array{daysBefore: int, percent: int}>
     */
    public function getTiers(): array
    {
        $raw = (string) $this->settingsService->get(SettingsService::KEY_CANCELLATION_POLICY);
        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            return [];
        }

        $tiers = [];
        foreach ($decoded as $tier) {
            if (!is_array($tier) || !isset($tier['daysBefore'], $tier['percent'])) {
                continue;
            }
            $daysBefore = (int) $tier['daysBefore'];
            $percent = (int) $tier['percent'];
            if ($daysBefore < 0 || $percent < 0 || $percent > 100) {
                continue;
            }
            $tiers[] = ['daysBefore' => $daysBefore, 'percent' => $percent];
        }

        usort($tiers, static fn (array $a, array $b) => $a['daysBefore'] <=> $b['daysBefore']);

        return $tiers;
    }

    /**
     * Vollständige Konditionen-Übersicht für eine Buchung mit konkreten
     * Zeiträumen (Datumsgrenzen) je Stufe und der aktuell gültigen Gebühr.
     *
     * @return array{
     *     daysUntilCheckIn: int,
     *     freeUntil: ?string,
     *     tiers: array<int, array{daysBefore: int, percent: int, from: string, to: string}>,
     *     applicable: array{percent: int, fee: float, deadline: ?string}
     * }
     */
    public function getConditions(Booking $booking, ?\DateTimeInterface $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        $checkIn = \DateTimeImmutable::createFromInterface($booking->getStartDate());
        $daysUntil = (int) $today->diff($checkIn)->format('%r%a');
        $total = (float) $booking->getTotalPrice();

        $tiers = $this->getTiers();

        $tierWindows = [];
        $applicable = ['percent' => 0, 'fee' => 0.0, 'deadline' => null];
        $matched = false;

        foreach ($tiers as $index => $tier) {
            $from = (clone $checkIn)->modify(sprintf('-%d days', $tier['daysBefore']));
            $previous = $tiers[$index - 1] ?? null;
            $to = $previous === null
                ? $checkIn
                : (clone $checkIn)->modify(sprintf('-%d days', $previous['daysBefore']));

            $tierWindows[] = [
                'daysBefore' => $tier['daysBefore'],
                'percent' => $tier['percent'],
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ];

            if (!$matched && $daysUntil <= $tier['daysBefore']) {
                $matched = true;
                $applicable = [
                    'percent' => $tier['percent'],
                    'fee' => round($total * $tier['percent'] / 100, 2),
                    'deadline' => $from->format('Y-m-d'),
                ];
            }
        }

        $freeUntil = null;
        if ($tiers !== [] && $tiers[0]['daysBefore'] > 0) {
            $freeUntil = (clone $checkIn)
                ->modify(sprintf('-%d days', $tiers[0]['daysBefore']))
                ->modify('-1 day')
                ->format('Y-m-d');
        }

        return [
            'daysUntilCheckIn' => $daysUntil,
            'freeUntil' => $freeUntil,
            'tiers' => $tierWindows,
            'applicable' => $applicable,
        ];
    }

    /**
     * Aktuell anfallende Stornogebühr in Prozent (0 = kostenlos).
     */
    public function getApplicablePercent(Booking $booking, ?\DateTimeInterface $today = null): int
    {
        return $this->getConditions($booking, $today)['applicable']['percent'];
    }
}
