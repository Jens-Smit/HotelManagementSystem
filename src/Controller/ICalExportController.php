<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\Room;
use App\Repository\RoomRepository;
use App\Service\ICalExportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Öffentlicher iCal-Belegungs-Feed pro Wohnung, geschützt durch
 * ein nicht erratbares Token in der URL.
 */
#[AsController]
class ICalExportController extends AbstractController
{
    #[Route('/ical/{slug}/{token}.ics', name: 'ical_export', methods: ['GET'])]
    public function export(string $slug, string $token, RoomRepository $roomRepository, ICalExportService $exportService): Response
    {
        $room = $roomRepository->findOneBy(['slug' => $slug]);

        if (!$room || !$room->isActive() || !hash_equals($room->getIcalExportToken(), $token)) {
            // Einheitliche 404 ohne Aufschluss über Existenz der Wohnung
            return new Response('Not Found', Response::HTTP_NOT_FOUND, [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]);
        }

        return new Response($exportService->buildCalendar($room), Response::HTTP_OK, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => sprintf('inline; filename="%s.ics"', $slug),
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
