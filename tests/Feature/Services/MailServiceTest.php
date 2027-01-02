<?php

declare(strict_types=1);

use App\DTOs\Alerts\AlertMessageDto;
use App\Enums\DeliveryOutcome;
use App\Mail\BrandedMail;
use App\Services\Mail\MailService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

const SECRET_LINK = 'https://laradar.example/reset-password/a-secret-token';

beforeEach(function (): void {
    $this->logged = [];
    Log::listen(function (MessageLogged $message): void {
        $this->logged[] = [$message->message, $message->context];
    });
    $this->send = fn (): bool => app(MailService::class)
        ->send('sam@acme.example', 'Subject', 'Heading', 'Paragraph', 'Button', SECRET_LINK, 'Note');
    $this->entry = ['label' => 'Fault of customer 7', 'text' => '3 times', 'time' => '14:00', 'link' => 'https://laradar.example/e', 'message' => null];
    $this->sendAlert = fn (): DeliveryOutcome => app(MailService::class)->sendAlert('sam@acme.example', new AlertMessageDto(
        'Subject', 'Heading', 'Paragraph', [$this->entry], null, 'Button', 'https://laradar.example/list', 'Note',
    ));
});

it('is off until somebody sets a mailer', function (): void {
    // Without what phpunit.xml sets.
    $variables = ['MAIL_MAILER' => $_ENV['MAIL_MAILER'] ?? null];
    unset($_ENV['MAIL_MAILER'], $_SERVER['MAIL_MAILER']);
    putenv('MAIL_MAILER');

    try {
        $config = require config_path('mail.php');
    } finally {
        $_ENV['MAIL_MAILER'] = $_SERVER['MAIL_MAILER'] = $variables['MAIL_MAILER'];
        putenv("MAIL_MAILER={$variables['MAIL_MAILER']}");
    }

    expect($config['default'])->toBe('array')
        ->and($config['mailers']['smtp'])->toHaveKey('timeout', 10)->not->toHaveKey('url');
});

it('is on only when no mailer it can reach keeps or logs a mail', function (string $default, array $mailers, bool $isOn): void {
    config(['mail.default' => $default, 'mail.mailers' => [...config('mail.mailers'), ...$mailers]]);

    expect(app(MailService::class)->isOn())->toBe($isOn);

    if (! $isOn) {
        expect(($this->send)())->toBeFalse()->and($this->logged)->toBe([]);
    }
})->with([
    'smtp' => ['smtp', [], true],
    'array' => ['array', [], false],
    'log' => ['log', [], false],
    'log under another name' => ['ours', ['ours' => ['transport' => 'log']], false],
    // Of the framework: smtp, then log.
    'failover to log' => ['failover', [], false],
    'roundrobin with log' => ['roundrobin', ['roundrobin' => ['transport' => 'roundrobin', 'mailers' => ['log', 'smtp']]], false],
    'failover within a failover' => [
        'outer', ['outer' => ['transport' => 'failover', 'mailers' => ['smtp', 'failover']]], false,
    ],
    'failover over two servers' => [
        'both',
        ['both' => ['transport' => 'failover', 'mailers' => ['smtp', 'second']], 'second' => ['transport' => 'smtp']],
        true,
    ],
    'failover that lists itself' => ['loop', ['loop' => ['transport' => 'failover', 'mailers' => ['smtp', 'loop']]], false],
    'failover over nothing' => ['none', ['none' => ['transport' => 'failover', 'mailers' => []]], false],
    'undefined' => ['nobody-made-this', [], false],
    'no name' => ['', [], false],
]);

it('says that a mail failed, and logs neither the link nor the address', function (): void {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

    expect(($this->send)())->toBeFalse()
        ->and($this->logged)->toHaveCount(1)
        ->and($this->logged[0][0])->toBe('A mail could not be sent.')
        ->and($this->logged[0][1])->toHaveKeys(['error'])->toHaveCount(1)
        ->and(json_encode($this->logged))->not->toContain('a-secret-token')->not->toContain('sam@');
});

it('treats a mailer that cannot be built as a failed mail', function (): void {
    config(['mail.default' => 'odd', 'mail.mailers.odd' => ['transport' => 'carrier-pigeon']]);

    expect(($this->send)())->toBeFalse()
        ->and($this->logged)->toBe([['A mail could not be sent.', ['error' => InvalidArgumentException::class]]]);
});

it('sends one mail to the one address', function (): void {
    mailOn();

    expect(($this->send)())->toBeTrue();

    Mail::assertSentCount(1);
    Mail::assertSent(BrandedMail::class, fn (BrandedMail $mail): bool => $mail->hasTo('sam@acme.example')
        && $mail->hasSubject('Subject')
        && $mail->link === SECRET_LINK);
});

it('shows the link as a button and as text, and escapes everything', function (): void {
    $html = (new BrandedMail('<b>1</b>', '<b>2</b>', '<b>3</b>', '<b>4</b>', SECRET_LINK, '<b>5</b>'))->render();

    expect($html)->toContain('href="'.SECRET_LINK.'"', '>'.SECRET_LINK.'<')
        ->not->toContain('<b>');

    foreach (range(1, 5) as $number) {
        expect($html)->toContain("&lt;b&gt;{$number}&lt;/b&gt;");
    }
});

it('brings its mark along, and loads nothing from a server', function (): void {
    Mail::mailer('array')->to('sam@acme.example')->send(new BrandedMail('Subject', 'Heading', 'Paragraph', 'Button', SECRET_LINK, 'Note'));

    $email = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
    $html = $email->getHtmlBody();

    expect($email->getAttachments())->toHaveCount(1);
    [$mark] = $email->getAttachments();
    expect($mark->getMediaType().'/'.$mark->getMediaSubtype())->toBe('image/png')
        ->and($mark->getDisposition())->toBe('inline')
        ->and($mark->getBody())->toBe(file_get_contents(resource_path('images/mail-mark.png')))
        ->and(substr_count($html, '<img '))->toBe(1)
        ->and($html)->toContain('<img src="cid:'.$mark->getContentId().'"')
        // The button and the address below it.
        ->and(substr_count($html, 'http'))->toBe(2)
        ->and(substr_count($html, SECRET_LINK))->toBe(2);
});

it('lists the entries of an alert, escapes them, and loads nothing from a server', function (): void {
    $entry = array_map(fn (string $text): string => "<i>{$text}</i>", ['label' => 'l', 'text' => 't', 'time' => 'h', 'link' => 'k', 'message' => 'm']);
    $html = (new BrandedMail('1', '2', '3', '4', SECRET_LINK, '5', [$entry, [...$this->entry, 'link' => null]], '<i>more</i>'))->render();

    expect($html)->not->toContain('<i>')->not->toContain('src="http')
        ->toContain('href="&lt;i&gt;k&lt;/i&gt;"', '&lt;i&gt;l&lt;/i&gt;', '&lt;i&gt;m&lt;/i&gt;', '&lt;i&gt;more&lt;/i&gt;', 'Fault of customer 7')
        ->and(substr_count($html, '<a '))->toBe(2);
});

it('has no button without a link', function (): void {
    $html = (new BrandedMail('Subject', 'Heading', 'Paragraph', null, null, 'Note', [[...$this->entry, 'link' => null]]))->render();

    expect($html)->toContain('Fault of customer 7', 'Note')->not->toContain('<a ')->not->toContain('button');
});

it('has no trace of a list in a mail without one', function (): void {
    $html = (new BrandedMail('Subject', 'Heading', 'Paragraph', 'Button', SECRET_LINK, 'Note'))->render();

    expect(preg_match('~>Paragraph</p>\n {24}<p style="margin:0 0 24px;">\n {28}<a href~', $html))->toBe(1)
        ->and(substr_count($html, '<table'))->toBe(3);
});

describe('an alert', function (): void {
    it('is handed over', function (): void {
        $mails = smtpServer();

        expect(($this->sendAlert)())->toBe(DeliveryOutcome::Sent)->and(glob("{$mails}/*"))->toHaveCount(1)->and($this->logged)->toBe([]);
    });

    it('is not sent while mail is off', function (): void {
        expect(($this->sendAlert)())->toBe(DeliveryOutcome::Refused)->and($this->logged)->toBe([]);
    });

    it('says whether it may have arrived all the same', function (Closure $prepare, DeliveryOutcome $outcome): void {
        $prepare();

        expect(($this->sendAlert)())->toBe($outcome)
            ->and($this->logged)->toHaveCount(1)
            ->and($this->logged[0][1])->toHaveKeys(['error', 'outcome'])->toHaveCount(2)
            ->and(json_encode($this->logged))->not->toContain('customer 7')->not->toContain('sam@')->not->toContain('laradar.example');
    })->with([
        'nothing listens' => [function (): void {
            smtpServer();
            config(['mail.mailers.smtp.port' => 1]);
        }, DeliveryOutcome::Refused],
        'the server says no' => [fn () => smtpServer('refuse'), DeliveryOutcome::Refused],
        'TLS is insisted on' => [function (): void {
            smtpServer();
            config(['mail.mailers.smtp.require_tls' => true]);
        }, DeliveryOutcome::Refused],
        'an empty answer after the mail' => [fn () => smtpServer('drop'), DeliveryOutcome::Uncertain],
        'an answer that comes too late' => [fn () => smtpServer('late'), DeliveryOutcome::Uncertain],
        'silence' => [function (): void {
            smtpServer();
            config(['mail.mailers.smtp.port' => silentPort()]);
        }, DeliveryOutcome::Uncertain],
    ]);
});

it('makes links on APP_URL, whatever host the request names', function (): void {
    config(['app.url' => 'https://laradar.example/']);
    Route::get('/link-of-a-test/{token}', fn (string $token): string => app(MailService::class)->link('link-of-a-test', ['token' => $token]))
        ->name('link-of-a-test');
    Route::getRoutes()->refreshNameLookups();

    $this->get('http://evil.example/link-of-a-test/abc', ['Host' => 'evil.example'])
        ->assertContent('https://laradar.example/link-of-a-test/abc');
});
