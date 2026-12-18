<?php

namespace JoeDixon\Translation\Tests;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Filesystem\Filesystem;
use JoeDixon\Translation\TranslationBindingsServiceProvider;
use JoeDixon\Translation\TranslationServiceProvider;
use Orchestra\Testbench\TestCase;

/**
 * The UI mounts Vue on the complete page, so Vue compiles the HTML that Blade
 * rendered as a template. Blade does not escape curly braces, which means
 * every piece of text has to be rendered inside a `v-pre` element. Otherwise
 * a translation like `{{ ... }}` would be evaluated as JavaScript by Vue.
 */
class ViewTemplateInjectionTest extends TestCase
{
    private const PAYLOAD = '{{ 7*7 }}';

    private string $languagePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->languagePath = sys_get_temp_dir().'/laravel-translation-'.uniqid('', true);

        $filesystem = new Filesystem();
        $filesystem->copyDirectory(__DIR__.'/fixtures/lang', $this->languagePath);
        $filesystem->put(
            $this->languagePath.'/en.json',
            json_encode([self::PAYLOAD => self::PAYLOAD, '{{' => '}}', '' => ''])
        );
        $filesystem->put(
            $this->languagePath.'/en/test.php',
            '<?php return '.var_export(['hello' => self::PAYLOAD, self::PAYLOAD => 'Hello'], true).';'
        );

        app()['path.lang'] = $this->languagePath;
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->languagePath);

        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        return [
            TranslationServiceProvider::class,
            TranslationBindingsServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('translation.driver', 'file');
    }

    public static function pages(): array
    {
        return [
            'languages' => ['/languages'],
            'create language' => ['/languages/create'],
            'translations' => ['/languages/en/translations'],
            'translations of another language' => ['/languages/es/translations'],
            'translations filtered by group' => ['/languages/en/translations?group=test'],
            'translations with a payload as filter' => ['/languages/en/translations?filter='.self::PAYLOAD],
            'create translation' => ['/languages/en/translations/create'],
        ];
    }

    /**
     * @dataProvider pages
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_all_text_is_rendered_outside_of_the_vue_template(string $uri): void
    {
        $response = $this->get($uri)->assertOk();

        $this->assertAllTextIsExcludedFromVue($response->getContent());
    }

    public function test_translations_containing_a_vue_expression_are_rendered_literally(): void
    {
        $content = $this->get('/languages/en/translations')->assertOk()->getContent();

        $this->assertStringContainsString('<td v-pre>'.self::PAYLOAD.'</td>', $content);
        $this->assertStringContainsString('<td v-pre>{{</td>', $content);
        $this->assertStringContainsString('<td v-pre>}}</td>', $content);
        $this->assertAllTextIsExcludedFromVue($content);
    }

    public function test_flash_messages_are_rendered_outside_of_the_vue_template(): void
    {
        foreach (['success', 'error'] as $type) {
            $content = $this->withSession([$type => self::PAYLOAD])
                ->get('/languages')
                ->assertOk()
                ->getContent();

            $this->assertStringContainsString(self::PAYLOAD, $content);
            $this->assertAllTextIsExcludedFromVue($content);
        }
    }

    public function test_validation_errors_and_old_input_are_rendered_outside_of_the_vue_template(): void
    {
        $this->from('/languages/create')
            ->post('/languages', ['name' => self::PAYLOAD])
            ->assertRedirect('/languages/create')
            ->assertSessionHasErrors('locale');

        $content = $this->get('/languages/create')->assertOk()->getContent();

        $this->assertStringContainsString('class="error-text" v-pre', $content);
        $this->assertStringContainsString('value="'.e(self::PAYLOAD).'"', $content);
        $this->assertAllTextIsExcludedFromVue($content);
    }

    public function test_the_interactive_elements_are_still_compiled_by_vue(): void
    {
        $index = $this->get('/languages/en/translations')->assertOk()->getContent();
        $create = $this->get('/languages/en/translations/create')->assertOk()->getContent();

        foreach ([
            [$index, '//translation-input'],
            [$index, '//select[@*[name()="v-on:change"]="submit"]'],
            [$create, '//button[@*[name()="v-on:click"]="toggleAdvancedOptions"]'],
            [$create, '//div[@v-show="showAdvancedOptions"]'],
        ] as [$content, $expression]) {
            $elements = $this->xpath($content)->query($expression);

            $this->assertGreaterThan(0, $elements->length, $expression);

            foreach ($elements as $element) {
                $this->assertFalse($this->isExcludedFromVue($element), $expression.' must not be inside v-pre');
            }
        }
    }

    private function assertAllTextIsExcludedFromVue(string $content): void
    {
        $textNodes = $this->xpath($content)->query('//div[@id="app"]//text()[normalize-space() != ""]');

        $this->assertGreaterThan(0, $textNodes->length);

        foreach ($textNodes as $textNode) {
            $this->assertTrue(
                $this->isExcludedFromVue($textNode->parentNode),
                'The text "'.trim($textNode->textContent).'" is compiled by Vue, render it inside a v-pre element.'
            );
        }
    }

    private function isExcludedFromVue($node): bool
    {
        for (; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($node->hasAttribute('v-pre')) {
                return true;
            }
        }

        return false;
    }

    private function xpath(string $content): DOMXPath
    {
        $document = new DOMDocument();

        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$content);
        libxml_clear_errors();

        return new DOMXPath($document);
    }
}
