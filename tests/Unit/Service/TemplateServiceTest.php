<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\MessageTemplate;
use App\Repository\MessageTemplateRepository;
use App\Service\TemplateService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class TemplateServiceTest extends TestCase
{
    private MessageTemplateRepository&MockObject $repository;

    private TemplateService $service;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(MessageTemplateRepository::class);
        $this->service = new TemplateService($this->repository, new NullLogger());
    }

    public function testRenderReplacesKnownPlaceholders(): void
    {
        $template = new MessageTemplate();
        $template->setTemplateKey(TemplateService::KEY_DEPOSIT_REQUEST);
        $template->setName('Anzahlung');
        $template->setType(TemplateService::TYPE_EMAIL);
        $template->setSubject('Anzahlung {{deposit_amount}} EUR fuer {{guest_name}}');
        $template->setBody('<p>Hallo {{guest_name}}, bitte {{deposit_amount}} EUR bis {{deposit_due_date}}.</p>');
        $this->repository->method('findByKey')->willReturn($template);

        $rendered = $this->service->render(TemplateService::KEY_DEPOSIT_REQUEST, [
            'guest_name' => 'Max Mustermann',
            'deposit_amount' => '120,00',
            'deposit_due_date' => '01.02.2030',
        ]);

        $this->assertSame('Anzahlung 120,00 EUR fuer Max Mustermann', $rendered['subject']);
        $this->assertSame('<p>Hallo Max Mustermann, bitte 120,00 EUR bis 01.02.2030.</p>', $rendered['body']);
    }

    public function testRenderRemovesUnknownPlaceholders(): void
    {
        $template = new MessageTemplate();
        $template->setTemplateKey(TemplateService::KEY_DEPOSIT_REMINDER);
        $template->setName('Erinnerung');
        $template->setType(TemplateService::TYPE_EMAIL);
        $template->setSubject('Erinnerung');
        $template->setBody('Wert: {{does_not_exist}}!');
        $this->repository->method('findByKey')->willReturn($template);

        $rendered = $this->service->render(TemplateService::KEY_DEPOSIT_REMINDER, []);

        $this->assertSame('Wert: !', $rendered['body']);
    }

    public function testRenderFallsBackToDefaultsWhenTemplateMissing(): void
    {
        $this->repository->method('findByKey')->willReturn(null);

        $rendered = $this->service->render(TemplateService::KEY_DEPOSIT_REQUEST, [
            'guest_name' => 'Erika Muster',
            'room_name' => 'Seeblick',
            'start_date' => '01.02.2030',
            'end_date' => '05.02.2030',
            'nights' => '4',
            'total_price' => '400,00',
            'deposit_percent' => '30',
            'deposit_amount' => '120,00',
            'deposit_due_date' => '08.02.2030',
            'final_amount' => '280,00',
            'bank_details' => 'IBAN DE00',
        ]);

        $this->assertStringContainsString('Erika Muster', $rendered['body']);
        $this->assertStringContainsString('Seeblick', $rendered['body']);
        $this->assertStringContainsString('120,00', $rendered['body']);
        $this->assertStringContainsString('Anzahlung erforderlich', $rendered['subject']);
    }

    public function testRenderRejectsUnknownKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->render('unknown_key', []);
    }

    public function testEnsureDefaultsCreatesMissingTemplatesOnlyOnce(): void
    {
        $this->repository->expects($this->exactly(\count($this->service->defaults())))
            ->method('findByKey')
            ->willReturn(null);
        $this->repository->expects($this->exactly(\count($this->service->defaults())))
            ->method('save');

        $created = $this->service->ensureDefaults();
        $this->assertSame(\count($this->service->defaults()), $created);
    }

    public function testAllKnownKeysExposePlaceholders(): void
    {
        foreach (array_keys($this->service->defaults()) as $key) {
            $this->assertTrue($this->service->isKnownKey($key));
            $defaults = $this->service->defaults()[$key];
            $this->assertNotEmpty($defaults['placeholders']);
            $this->assertContains('{{guest_name}}', $defaults['placeholders']);
        }
    }
}
