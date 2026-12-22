<?php

namespace Poller\Tests\Web;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Poller\Web\Loader;
use Poller\Web\Services\Session;

/**
 * Every form that posts must carry the CSRF token, or the router rejects it. A new form added
 * without one would fail for users, so this checks every POST form the templates render, with
 * the token the Loader takes from a real session (each test runs in its own process for that).
 */
class FormTokenTest extends TestCase
{
    private string $savePath;

    protected function setUp(): void
    {
        $this->savePath = sys_get_temp_dir() . '/poller-form-test-' . bin2hex(random_bytes(4));
        mkdir($this->savePath);
        ini_set('session.save_path', $this->savePath);
        Session::start(['REQUEST_METHOD' => 'GET'], []);
    }

    protected function tearDown(): void
    {
        session_write_close();
        array_map('unlink', glob($this->savePath . '/*') ?: []);
        rmdir($this->savePath);
    }

    /**
     * Every POST form in the page as [action, token values], one entry per form, so a second
     * form posting to the same action is checked too.
     */
    private function postForms(string $html): array
    {
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $forms = [];
        foreach ($xpath->query('//form') as $form) {
            if (strtoupper($form->getAttribute('method')) !== 'POST') {
                continue;
            }
            $tokens = [];
            foreach ($xpath->query('.//input[@type="hidden"][@name="' . Session::CSRF_FIELD . '"]', $form) as $input) {
                $tokens[] = $input->getAttribute('value');
            }
            $forms[] = [$form->getAttribute('action'), $tokens];
        }
        return $forms;
    }

    #[RunInSeparateProcess]
    public function testEveryPostFormCarriesTheSessionToken(): void
    {
        $loader = new Loader();
        $token = $_SESSION['csrf_token'] ?? null;
        $this->assertIsString($token);
        $this->assertSame(64, strlen($token));
        $variables = [
            'version' => 'test',
            'tabs' => ['home' => 'true', 'settings' => 'false', 'devicecreds' => 'false', 'logs' => 'false'],
            'form_values' => ['settings' => []],
            'validation_errors' => ['settings' => [], 'devicecreds' => []],
            // One stored credential, so the per-row delete form is rendered too.
            'table_values' => ['credentials' => [['type' => 'ssh', 'english_type' => 'SSH', 'username' => 'admin']]],
            'logs' => [],
        ];

        $forms = array_merge(
            $this->postForms($loader->load('login.html')->render($variables)),
            $this->postForms($loader->load('main.html')->render($variables))
        );

        $this->assertEqualsCanonicalizing(
            ['/', '/logout', '/settings', '/credentials', '/delete_credential'],
            array_column($forms, 0)
        );
        foreach ($forms as [$action, $tokens]) {
            $this->assertSame([$token], $tokens, "form posting to $action must carry the CSRF token once");
        }
    }

    #[RunInSeparateProcess]
    public function testLogoutIsAFormNotALink(): void
    {
        $html = (new Loader())->load('main.html')->render([
            'tabs' => ['home' => 'true'],
            'form_values' => ['settings' => []],
            'validation_errors' => ['settings' => [], 'devicecreds' => []],
            'table_values' => ['credentials' => []],
            'logs' => [],
        ]);
        $this->assertStringNotContainsString('href="/logout"', $html);
    }
}
