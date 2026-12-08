<?php

namespace Tests\Unit\App\Service\Translation;

use App\Service\Translation\Dtos\TranslatableString;
use App\Service\Translation\Dtos\TranslationProgress;
use App\Service\Translation\TranslationCatalogService;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('TranslationCatalogService')]
final class TranslationCatalogServiceTest extends TestCase
{
    private string $langPath;

    private string $originalLangPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalLangPath = $this->app->langPath();
        $this->langPath         = sprintf('%s/ksg-lang-%s', sys_get_temp_dir(), uniqid());
        $this->app->useLangPath($this->langPath);

        $this->writeGroup('en_US', 'view_home', [
            'title'  => 'Home',
            'footer' => ['developer' => 'Developer', 'about' => 'About', 'empty' => ''],
            'list'   => ['First', 'Second'],
        ]);
        $this->writeGroup('en_US', 'npcs', ['1' => 'Kobold']);
        $this->writeGroup('de_DE', 'view_home', ['title' => 'Startseite (Mensch)', 'footer' => ['developer' => '']]);
        $this->writeGroup('de_DE_ai', 'view_home', ['title' => 'Startseite', 'footer' => ['developer' => 'Entwickler']]);
        $this->writeGroup('de_DE', 'npcs', ['1' => 'Kobold']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->langPath);
        $this->app->useLangPath($this->originalLangPath);

        parent::tearDown();
    }

    #[Test]
    public function getLocales_givenConfiguredLanguages_returnsHumanLocalesWithoutTheSourceLocale(): void
    {
        // Arrange
        $service = $this->createService();

        // Act
        $locales = $service->getLocales();

        // Assert
        $this->assertSame('Deutsch', $locales->get('de_DE'));
        $this->assertTrue($locales->has('uk_UA'));
        $this->assertFalse($locales->has('de_DE_ai'));
        $this->assertFalse($locales->has('en_US'));
        $this->assertFalse($locales->has('ho_HO'));
    }

    #[Test]
    public function getGroups_givenAnExcludedGroup_leavesItOut(): void
    {
        // Arrange
        $service = $this->createService();

        // Act
        $groups = $service->getGroups();

        // Assert
        $this->assertSame(['view_home'], $groups->all());
    }

    #[Test]
    public function getStrings_givenAGroup_returnsEveryNonEmptySourceStringWithItsTranslations(): void
    {
        // Arrange
        $service = $this->createService();

        // Act
        $strings = $service->getStrings('de_DE', 'view_home');

        // Assert
        $this->assertSame(
            ['view_home.title', 'view_home.footer.developer', 'view_home.footer.about', 'view_home.list.0', 'view_home.list.1'],
            $strings->keys()->all(),
        );
        $this->assertEquals(
            new TranslatableString('view_home.title', 'Home', 'Startseite (Mensch)', 'Startseite'),
            $strings->get('view_home.title'),
        );
        $this->assertEquals(
            new TranslatableString('view_home.footer.developer', 'Developer', '', 'Entwickler'),
            $strings->get('view_home.footer.developer'),
        );
        $this->assertEquals(
            new TranslatableString('view_home.footer.about', 'About', '', ''),
            $strings->get('view_home.footer.about'),
        );
    }

    #[Test]
    public function getStrings_givenAnExcludedGroupOrUnknownLocale_returnsNothing(): void
    {
        // Arrange
        $service = $this->createService();

        // Act
        $excludedGroup = $service->getStrings('de_DE', 'npcs');
        $aiLocale      = $service->getStrings('de_DE_ai', 'view_home');
        $sourceLocale  = $service->getStrings('en_US', 'view_home');

        // Assert
        $this->assertCount(5, $service->getStrings('de_DE', 'view_home'));
        $this->assertCount(0, $excludedGroup);
        $this->assertCount(0, $aiLocale);
        $this->assertCount(0, $sourceLocale);
    }

    #[Test]
    public function getString_givenAKey_returnsThatStringOrNull(): void
    {
        // Arrange
        $service = $this->createService();

        // Act
        $string  = $service->getString('de_DE', 'view_home.footer.developer');
        $missing = $service->getString('de_DE', 'view_home.footer.missing');

        // Assert
        $this->assertSame('Developer', $string?->source);
        $this->assertNull($missing);
    }

    #[Test]
    public function currentTranslation_givenHumanAndAiTranslations_prefersTheHumanOne(): void
    {
        // Arrange
        $both   = new TranslatableString('a.b', 'Home', 'Mensch', 'KI');
        $aiOnly = new TranslatableString('a.b', 'Home', '', 'KI');

        // Act & Assert
        $this->assertSame('Mensch', $both->currentTranslation());
        $this->assertSame('KI', $aiOnly->currentTranslation());
    }

    #[Test]
    public function getLocaleProgress_givenHumanAndAiTranslations_sumsEveryGroupAndCountsAiOnlyStringsApart(): void
    {
        // Arrange
        $this->writeGroup('en_US', 'view_common', ['save' => 'Save', 'cancel' => 'Cancel']);
        $this->writeGroup('de_DE', 'view_common', ['save' => 'Speichern']);
        $this->writeGroup('de_DE_ai', 'view_common', ['save' => 'Sichern', 'cancel' => 'Abbrechen']);
        $service = $this->createService();

        // Act
        $progress = $service->getLocaleProgress();

        // Assert
        $this->assertEquals(new TranslationProgress(7, 2, 2), $progress->get('de_DE'));
        $this->assertEquals(new TranslationProgress(7, 0, 0), $progress->get('fr_FR'));
        $this->assertFalse($progress->has('de_DE_ai'));
    }

    #[Test]
    public function getGroupProgress_givenALocale_returnsTheProgressOfEachOpenGroup(): void
    {
        // Arrange
        $service = $this->createService();

        // Act
        $progress = $service->getGroupProgress('de_DE');
        $unknown  = $service->getGroupProgress('de_DE_ai');

        // Assert
        $this->assertSame(['view_home'], $progress->keys()->all());
        $this->assertEquals(new TranslationProgress(5, 1, 1), $progress->get('view_home'));
        $this->assertTrue($unknown->isEmpty());
    }

    #[Test]
    public function humanPercentage_givenAPartialTranslation_roundsDown(): void
    {
        // Arrange
        $progress = new TranslationProgress(3, 2, 1);
        $empty    = new TranslationProgress(0, 0, 0);

        // Act & Assert
        $this->assertSame(66, $progress->humanPercentage());
        $this->assertSame(33, $progress->aiOnlyPercentage());
        $this->assertSame(0, $empty->humanPercentage());
    }

    private function createService(): TranslationCatalogService
    {
        return new TranslationCatalogService(new Translator(new FileLoader(new Filesystem(), $this->langPath), 'en_US'));
    }

    /**
     * @param array<string|int, mixed> $lines
     */
    private function writeGroup(string $locale, string $group, array $lines): void
    {
        File::ensureDirectoryExists(sprintf('%s/%s', $this->langPath, $locale));
        File::put(sprintf('%s/%s/%s.php', $this->langPath, $locale, $group), sprintf("<?php\n\nreturn %s;\n", var_export($lines, true)));
    }
}
