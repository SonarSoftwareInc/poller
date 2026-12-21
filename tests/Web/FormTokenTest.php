<?php

namespace Poller\Tests\Web;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use Poller\Web\Loader;
use Poller\Web\Services\Session;

/**
 * Every form that posts must carry the CSRF token, or the router rejects it. A new form added
 * without one would fail for users, so this checks every POST form the templates render.
 */
class FormTokenTest extends TestCase
{
    private const TOKEN = 'test-token-0123456789abcdef';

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
            $forms[$form->getAttribute('action')] = $tokens;
        }
        return $forms;
    }

    public function testEveryPostFormCarriesTheToken(): void
    {
        $loader = new Loader();
        $variables = [
            'csrf_token' => self::TOKEN,
            'version' => 'test',
            'tabs' => ['home' => 'true', 'settings' => 'false', 'devicecreds' => 'false', 'logs' => 'false'],
            'form_values' => ['settings' => []],
            'validation_errors' => ['settings' => [], 'devicecreds' => []],
            // One stored credential, so the per-row delete form is rendered too.
            'table_values' => ['credentials' => [['type' => 'ssh', 'english_type' => 'SSH', 'username' => 'admin']]],
            'logs' => [],
        ];

        $forms = $this->postForms($loader->load('login.html')->render($variables))
            + $this->postForms($loader->load('main.html')->render($variables));

        $this->assertEqualsCanonicalizing(
            ['/', '/logout', '/settings', '/credentials', '/delete_credential'],
            array_keys($forms)
        );
        foreach ($forms as $action => $tokens) {
            $this->assertSame([self::TOKEN], $tokens, "form posting to $action must carry the CSRF token once");
        }
    }

    public function testLogoutIsAFormNotALink(): void
    {
        $html = (new Loader())->load('main.html')->render([
            'csrf_token' => self::TOKEN,
            'tabs' => ['home' => 'true'],
            'form_values' => ['settings' => []],
            'validation_errors' => ['settings' => [], 'devicecreds' => []],
            'table_values' => ['credentials' => []],
            'logs' => [],
        ]);
        $this->assertStringNotContainsString('href="/logout"', $html);
    }
}
