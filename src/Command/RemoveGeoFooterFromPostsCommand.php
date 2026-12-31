<?php
declare(strict_types=1);

namespace App\Command;

use App\Entity\Post;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Entfernt den automatisch erzeugten Geo-Footer aus dem Content aller
 * Beiträge (z.B. "Geokoordinaten: 52.5236, 13.411" gefolgt von
 * "Hinweis: Angaben ohne separate Prüfung sind Schätzungen und keine
 * gesicherten Fakten."). Der Lauf ist idempotent.
 */
#[AsCommand(
    name: 'app:posts:remove-geo-footer',
    description: 'Entfernt Geokoordinaten- und Schätzungs-Hinweise aus dem Content aller Beiträge',
)]
class RemoveGeoFooterFromPostsCommand extends Command
{
    private const GEO_LINE = '/^[ \t]*(?:<(?:p|div|blockquote)[^>]*>[ \t]*)?geokoordinaten:[^\r\n]*(?:<\/(?:p|div|blockquote)>)?[ \t]*$/imu';
    private const DISCLAIMER_LINE = '/^[ \t]*(?:<(?:p|div|blockquote)[^>]*>[ \t]*)?hinweis:[ \t]*angaben[^\r\n]*(?:<\/(?:p|div|blockquote)>)?[ \t]*$/imu';
    private const HTML_BREAK = '/<br\s*\/?>\s*(?:geokoordinaten:|hinweis:\s*angaben)/imu';
    /**
     * Ganze HTML-Absätze entfernen, deren Text mit "Geokoordinaten: <Zahl>"
     * oder "Hinweis: Angaben" beginnt – auch wenn alles in einer Zeile steht.
     */
    private const GEO_ELEMENT = '/<(p|div|blockquote)\b[^>]*>(?:(?!<\/\1>).)*?(?:geokoordinaten:\s*[-0-9]|hinweis:\s*angaben)(?:(?!<\/\1>).)*?<\/\1>/isu';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Nur anzeigen, was entfernt würde, ohne zu speichern'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        /** @var array<Post> $posts */
        $posts = $this->entityManager->getRepository(Post::class)->findAll();

        $cleaned = 0;
        foreach ($posts as $post) {
            $content = $post->getContent();
            if ($content === null) {
                continue;
            }

            $newContent = $this->stripGeoFooter($content);
            if ($newContent === $content) {
                continue;
            }

            $io->writeln(sprintf('  Beitrag "%s" bereinigt', $post->getTitle() ?? $post->getSlug() ?? $post->getId()));

            $post->setContent($newContent);
            $cleaned++;
        }

        if ($cleaned > 0 && !$dryRun) {
            $this->entityManager->flush();
        }

        $io->success(sprintf(
            '%s%d Beitrag(s) enthalten den Geo-Footer%s.',
            $dryRun ? 'Dry-Run: ' : '',
            $cleaned,
            $dryRun ? ' – nichts gespeichert' : ' – bereinigt und gespeichert',
        ));

        if ($cleaned > 0) {
            $this->logger->info('Geo-Footer aus Beiträgen entfernt', ['posts' => $cleaned, 'dry_run' => $dryRun]);
        }

        return Command::SUCCESS;
    }

    public function stripGeoFooter(string $content): string
    {
        // Ganze Absätze entfernen (HTML, ggf. alles in einer Zeile)
        $content = preg_replace(self::GEO_ELEMENT, '', $content) ?? $content;

        // "… Text<br>Geokoordinaten: …" → Umbruch kappen, damit keine leere Zeile bleibt
        $content = preg_replace(self::HTML_BREAK, '<br>', $content) ?? $content;

        // Freistehende Textzeilen entfernen (Plain-Text-Beiträge)
        $content = preg_replace(self::GEO_LINE, '', $content) ?? $content;
        $content = preg_replace(self::DISCLAIMER_LINE, '', $content) ?? $content;

        // Leerzeilen und trailing whitespace aufräumen
        $content = preg_replace("/\n{3,}/", "\n\n", $content) ?? $content;

        return trim($content);
    }
}
