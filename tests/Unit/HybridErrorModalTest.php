<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

final class HybridErrorModalTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        $this->testSessionFlashAndPullErrorModal();
        $this->testResolveErrorMeta();
        $this->testResolveSafeInternalReferer();
        $this->testAbortJsonRequestReturnsJsonEnvelope();
        $this->testAbortWithInternalRefererRedirectsAndFlashesModal();
        $this->testAbortDirectNavigationLoggedInRendersAppLayoutWithRealStatus();
        $this->testAbortDirectNavigationGuestRendersGuestLayout();
        $this->testAbort500And401NeverRedirectToReferer();
        $this->testFlashMessagesPartialRendersDeclarativeErrorModalTrigger();

        echo "[OK] HybridErrorModalTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf(
                    'Assertion fehlgeschlagen (%s): Erwartet %s, erhalten %s',
                    $message,
                    var_export($expected, true),
                    var_export($actual, true)
                )
            );
        }
    }

    /**
     * @param array<string, string> $serverOverrides
     */
    private function createRequest(array $serverOverrides = []): Request
    {
        $_SERVER = array_merge([
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI'    => '/app-procurement/42',
            'HTTP_HOST'      => 'serviceanker.local',
            'HTTPS'          => 'on',
            'HTTP_ACCEPT'    => 'text/html,application/xhtml+xml',
        ], $serverOverrides);

        return Request::capture();
    }

    private function testSessionFlashAndPullErrorModal(): void
    {
        $_SESSION = [];

        Session::flashErrorModal(403, 'Zugriff verweigert', 'Keine Berechtigung.', 'danger');
        $pulled = Session::pullErrorModal();

        $this->assertTrue(is_array($pulled), 'Error-Modal sollte aus Session gelesen werden');
        $this->assertSame(403, $pulled['code'] ?? 0, 'Statuscode muss 403 sein');
        $this->assertSame('Zugriff verweigert', $pulled['title'] ?? '', 'Titel muss übereinstimmen');
        $this->assertSame('Keine Berechtigung.', $pulled['message'] ?? '', 'Nachricht muss übereinstimmen');
        $this->assertSame('danger', $pulled['severity'] ?? '', 'Severity muss danger sein');

        // Zweiter Abruf muss null liefern (Einmal-Anzeige)
        $this->assertSame(null, Session::pullErrorModal(), 'Error-Modal darf nur einmal gelesen werden');

        // Ungültige Severity fällt sicher auf danger zurück
        Session::flashErrorModal(404, 'Nicht gefunden', 'Fehlt.', 'invalid_type');
        $pulledFallback = Session::pullErrorModal();
        $this->assertSame('danger', $pulledFallback['severity'] ?? '', 'Ungültige Severity muss auf danger zurückfallen');
    }

    private function testResolveErrorMeta(): void
    {
        $m403 = Response::resolveErrorMeta(403);
        $this->assertSame('Zugriff verweigert', $m403['title'], '403 Titel');
        $this->assertSame('HTTP 403', $m403['badge'], '403 Badge');
        $this->assertSame('danger', $m403['severity'], '403 Severity');

        $m404 = Response::resolveErrorMeta(404);
        $this->assertSame('Seite nicht gefunden', $m404['title'], '404 Titel');
        $this->assertSame('HTTP 404', $m404['badge'], '404 Badge');
        $this->assertSame('warning', $m404['severity'], '404 Severity');

        $m419 = Response::resolveErrorMeta(419);
        $this->assertSame('HTTP 419', $m419['badge'], '419 Badge');
        $this->assertSame('warning', $m419['severity'], '419 Severity');

        $m500 = Response::resolveErrorMeta(500);
        $this->assertSame('Systemfehler aufgetreten', $m500['title'], '500 Titel');
        $this->assertSame('danger', $m500['severity'], '500 Severity');
    }

    private function testResolveSafeInternalReferer(): void
    {
        // 1. Gültiger interner Referer mit Query
        $reqValid = $this->createRequest([
            'HTTP_REFERER' => 'https://serviceanker.local/app-procurement?filter=open',
        ]);
        $this->assertSame(
            '/app-procurement?filter=open',
            Response::resolveSafeInternalReferer($reqValid),
            'Gültiger interner Referer muss relativen Pfad inkl. Query liefern'
        );

        // 2. Standard-Port-Normalisierung (:443 bei https)
        $reqPort = $this->createRequest([
            'HTTP_REFERER' => 'https://serviceanker.local:443/tickets',
        ]);
        $this->assertSame('/tickets', Response::resolveSafeInternalReferer($reqPort), 'Standardport 443 muss normalisiert werden');

        // 3. Externer Referer (CWE-601 Open Redirect Schutz)
        $reqExternal = $this->createRequest([
            'HTTP_REFERER' => 'https://evil.example.com/tickets',
        ]);
        $this->assertSame(null, Response::resolveSafeInternalReferer($reqExternal), 'Externer Referer muss abgelehnt werden');

        // 4. Auth-Route als Referer
        $reqAuth = $this->createRequest([
            'HTTP_REFERER' => 'https://serviceanker.local/login',
        ]);
        $this->assertSame(null, Response::resolveSafeInternalReferer($reqAuth), 'Auth-Route darf kein Referer-Ziel sein');

        // 5. GET-Loop-Schutz (identische URL)
        $reqLoop = $this->createRequest([
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI'    => '/app-procurement/42',
            'HTTP_REFERER'   => 'https://serviceanker.local/app-procurement/42',
        ]);
        $this->assertSame(null, Response::resolveSafeInternalReferer($reqLoop), 'GET-Selbstweiterleitung muss verhindert werden');

        // 6. POST auf identischer URL (z. B. 419 CSRF) darf zurück zur GET-Seite leiten
        $reqPost = $this->createRequest([
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI'    => '/app-procurement/42',
            'HTTP_REFERER'   => 'https://serviceanker.local/app-procurement/42',
        ]);
        $this->assertSame('/app-procurement/42', Response::resolveSafeInternalReferer($reqPost), 'POST darf auf GET-Referer zurückleiten');
    }

    private function testAbortJsonRequestReturnsJsonEnvelope(): void
    {
        $_SESSION = [];
        $req = $this->createRequest([
            'HTTP_ACCEPT'  => 'application/json',
            'HTTP_REFERER' => 'https://serviceanker.local/app-procurement',
        ]);

        $capturedData = null;
        $capturedStatus = 0;

        Response::$jsonHandler = static function (array $data, int $status) use (&$capturedData, &$capturedStatus): never {
            $capturedData = $data;
            $capturedStatus = $status;
            throw new RuntimeException('JSON_INTERCEPTED');
        };

        try {
            Response::abort($req, 403, 'Keine API-Berechtigung.');
        } catch (RuntimeException $e) {
            $this->assertSame('JSON_INTERCEPTED', $e->getMessage(), 'JSON-Handler sollte greifen');
        } finally {
            Response::$jsonHandler = null;
        }

        $this->assertSame(403, $capturedStatus, 'JSON-Statuscode muss 403 sein');
        $this->assertSame(false, $capturedData['success'] ?? null, 'JSON-Envelope success=false');
        $this->assertSame('Keine API-Berechtigung.', $capturedData['error']['message'] ?? '', 'JSON-Fehlermeldung');
        $this->assertSame(null, Session::pullErrorModal(), 'JSON-Request darf kein Session-Modal setzen');
    }

    private function testAbortWithInternalRefererRedirectsAndFlashesModal(): void
    {
        $_SESSION = ['user_id' => 7];
        $req = $this->createRequest([
            'REQUEST_URI'  => '/app-procurement/99',
            'HTTP_REFERER' => 'https://serviceanker.local/app-procurement',
        ]);

        $redirectUrl = null;
        $redirectStatus = 0;

        Response::$redirectHandler = static function (string $url, int $status) use (&$redirectUrl, &$redirectStatus): never {
            $redirectUrl = $url;
            $redirectStatus = $status;
            throw new RuntimeException('REDIRECT_INTERCEPTED');
        };

        try {
            Response::abort($req, 403, 'Du hast keine Berechtigung, diese Beschaffungsakte einzusehen.');
        } catch (RuntimeException $e) {
            $this->assertSame('REDIRECT_INTERCEPTED', $e->getMessage(), 'Redirect-Handler sollte greifen');
        } finally {
            Response::$redirectHandler = null;
        }

        $this->assertSame('/app-procurement', $redirectUrl, 'Redirect muss zurück zum sicheren internen Referer gehen');
        $this->assertSame(302, $redirectStatus, 'Redirect-Status muss 302 sein');

        $modal = Session::pullErrorModal();
        $this->assertTrue(is_array($modal), 'Fehler-Modal muss in Session hinterlegt sein');
        $this->assertSame(403, $modal['code'] ?? 0, 'Modal-Statuscode 403');
        $this->assertSame('Zugriff verweigert', $modal['title'] ?? '', 'Modal-Titel');
        $this->assertSame('Du hast keine Berechtigung, diese Beschaffungsakte einzusehen.', $modal['message'] ?? '', 'Modal-Nachricht');
    }

    private function testAbortDirectNavigationLoggedInRendersAppLayoutWithRealStatus(): void
    {
        $_SESSION = [
            'user_id'   => 7,
            'role_slug' => 'requester',
            'user'      => ['id' => 7, 'full_name' => 'Max Mustermann', 'role_label' => 'Melder'],
        ];
        $req = $this->createRequest([
            'REQUEST_URI' => '/app-procurement/99',
        ]);

        $renderedHtml = '';
        $renderedStatus = 0;

        Response::$htmlHandler = static function (string $html, int $status) use (&$renderedHtml, &$renderedStatus): never {
            $renderedHtml = $html;
            $renderedStatus = $status;
            throw new RuntimeException('HTML_INTERCEPTED');
        };

        try {
            Response::abort($req, 403, 'Direktaufruf gesperrt.');
        } catch (RuntimeException $e) {
            $this->assertSame('HTML_INTERCEPTED', $e->getMessage(), 'HTML-Handler sollte greifen');
        } finally {
            Response::$htmlHandler = null;
        }

        $this->assertSame(403, $renderedStatus, 'Echter HTTP-Statuscode 403 muss erhalten bleiben');
        $this->assertTrue(str_contains($renderedHtml, 'layout-app'), 'Eingeloggter Nutzer muss App-Layout erhalten');
        $this->assertTrue(str_contains($renderedHtml, 'http-error-card'), 'Fehler-Karte muss gerendert werden');
        $this->assertTrue(str_contains($renderedHtml, 'HTTP 403'), 'Status-Badge HTTP 403 muss enthalten sein');
        $this->assertTrue(str_contains($renderedHtml, '<h2 class="http-error-title">Zugriff verweigert</h2>'), 'Im App-Layout muss h2 statt h1 verwendet werden');
        $this->assertTrue(str_contains($renderedHtml, 'Direktaufruf gesperrt.'), 'Fehlermeldung muss enthalten sein');
        $this->assertTrue(str_contains($renderedHtml, 'data-history-back="true"'), 'Deklarativer Zurück-Button muss vorhanden sein');
    }

    private function testAbortDirectNavigationGuestRendersGuestLayout(): void
    {
        $_SESSION = [];
        $req = $this->createRequest([
            'REQUEST_URI' => '/nicht-vorhanden',
        ]);

        $renderedHtml = '';
        $renderedStatus = 0;

        Response::$htmlHandler = static function (string $html, int $status) use (&$renderedHtml, &$renderedStatus): never {
            $renderedHtml = $html;
            $renderedStatus = $status;
            throw new RuntimeException('HTML_INTERCEPTED');
        };

        try {
            Response::abort($req, 404, 'Ressource existiert nicht.');
        } catch (RuntimeException $e) {
            $this->assertSame('HTML_INTERCEPTED', $e->getMessage(), 'HTML-Handler sollte greifen');
        } finally {
            Response::$htmlHandler = null;
        }

        $this->assertSame(404, $renderedStatus, 'Echter HTTP-Statuscode 404 muss erhalten bleiben');
        $this->assertTrue(str_contains($renderedHtml, 'layout-guest'), 'Gast muss Guest-Layout erhalten');
        $this->assertTrue(str_contains($renderedHtml, '<h2 class="http-error-title">Seite nicht gefunden</h2>'), 'Fehler-Titel muss korrekt gerendert werden');
        $this->assertTrue(str_contains($renderedHtml, 'Zur Anmeldung'), 'Gast-Ansicht muss Link zur Anmeldung enthalten');
    }

    private function testAbort500And401NeverRedirectToReferer(): void
    {
        $_SESSION = ['user_id' => 7, 'role_slug' => 'admin'];

        foreach ([500, 401] as $statusCode) {
            $req = $this->createRequest([
                'REQUEST_URI'  => '/tickets/123',
                'HTTP_REFERER' => 'https://serviceanker.local/tickets',
            ]);

            $redirected = false;
            $renderedStatus = 0;

            Response::$redirectHandler = static function () use (&$redirected): never {
                $redirected = true;
                throw new RuntimeException('UNEXPECTED_REDIRECT');
            };
            Response::$htmlHandler = static function (string $html, int $status) use (&$renderedStatus): never {
                $renderedStatus = $status;
                throw new RuntimeException('HTML_INTERCEPTED');
            };

            try {
                Response::abort($req, $statusCode, "Fehler {$statusCode}");
            } catch (RuntimeException $e) {
                $this->assertSame('HTML_INTERCEPTED', $e->getMessage(), "Status {$statusCode} muss direkt gerendert werden");
            } finally {
                Response::$redirectHandler = null;
                Response::$htmlHandler = null;
            }

            $this->assertSame(false, $redirected, "Status {$statusCode} darf keinen Referer-Redirect auslösen");
            $this->assertSame($statusCode, $renderedStatus, "Status {$statusCode} muss unverändert gesendet werden");
        }
    }

    private function testFlashMessagesPartialRendersDeclarativeErrorModalTrigger(): void
    {
        $_SESSION = [];
        Session::flashErrorModal(403, 'Zugriff verweigert', 'Akte <gesperrt> & "vertraulich"', 'danger');

        ob_start();
        require dirname(__DIR__, 2) . '/views/partials/flash_messages.php';
        $html = (string) ob_get_clean();

        $this->assertTrue(str_contains($html, 'data-error-modal="true"'), 'Deklarativer Trigger muss vorhanden sein');
        $this->assertTrue(str_contains($html, 'data-error-code="403"'), 'Code-Attribut muss gesetzt sein');
        $this->assertTrue(str_contains($html, 'Akte &lt;gesperrt&gt; &amp; &quot;vertraulich&quot;'), 'Nachricht muss XSS-sicher escaped sein');
        $this->assertSame(null, Session::pullErrorModal(), 'Partial muss die Meldung atomar konsumiert haben');
    }
}
