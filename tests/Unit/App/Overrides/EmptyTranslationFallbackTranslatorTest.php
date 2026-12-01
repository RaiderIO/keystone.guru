<?php

namespace Tests\Unit\App\Overrides;

use App\Overrides\AiLocaleMessageSelector;
use App\Overrides\EmptyTranslationFallbackTranslator;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('EmptyTranslationFallbackTranslator')]
final class EmptyTranslationFallbackTranslatorTest extends TestCase
{
    #[Test]
    public function get_givenLocaleWithTranslation_returnsThatTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslator(['name' => 'Priorat der Heiligen Flamme'], ['name' => 'Priory of the Sacred Flame']);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('Priorat der Heiligen Flamme', $line);
    }

    #[Test]
    public function get_givenLocaleWithEmptyTranslation_returnsFallbackTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslator(['name' => ''], ['name' => 'Priory of the Sacred Flame']);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('Priory of the Sacred Flame', $line);
    }

    #[Test]
    public function get_givenLocaleWithEmptyTranslationAndReplacements_returnsFallbackTranslationWithReplacements(): void
    {
        // Arrange
        $translator = $this->createTranslator(['title' => ''], ['title' => 'NPC :name']);

        // Act
        $line = $translator->get('dungeons.title', ['name' => 'Kobold']);

        // Assert
        $this->assertSame('NPC Kobold', $line);
    }

    #[Test]
    public function get_givenEmptyTranslationInLocaleAndFallback_returnsEmptyString(): void
    {
        // Arrange
        $translator = $this->createTranslator(['decimal' => ''], ['decimal' => '']);

        // Act
        $line = $translator->get('dungeons.decimal');

        // Assert
        $this->assertSame('', $line);
    }

    #[Test]
    public function get_givenEmptyTranslationAndKeyMissingFromFallback_returnsEmptyString(): void
    {
        // Arrange
        $translator = $this->createTranslator(['name' => ''], []);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('', $line);
    }

    #[Test]
    public function get_givenEmptyTranslationWithFallbackDisabled_returnsEmptyString(): void
    {
        // Arrange
        $translator = $this->createTranslator(['name' => ''], ['name' => 'Priory of the Sacred Flame']);

        // Act
        $line = $translator->get('dungeons.name', [], null, false);

        // Assert
        $this->assertSame('', $line);
    }

    #[Test]
    public function get_givenEmptyTranslationInFallbackLocaleItself_returnsEmptyString(): void
    {
        // Arrange
        $translator = $this->createTranslator(['name' => 'Priorat der Heiligen Flamme'], ['name' => '']);

        // Act
        $line = $translator->get('dungeons.name', [], 'en_US');

        // Assert
        $this->assertSame('', $line);
    }

    #[Test]
    public function get_givenMissingKey_returnsTheKey(): void
    {
        // Arrange
        $translator = $this->createTranslator([], []);

        // Act
        $line = $translator->get('dungeons.missing');

        // Assert
        $this->assertSame('dungeons.missing', $line);
    }

    #[Test]
    public function choice_givenLocaleWithEmptyTranslation_returnsFallbackTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslator(['routes' => ''], ['routes' => ':count route|:count routes']);

        // Act
        $line = $translator->choice('dungeons.routes', 3);

        // Assert
        $this->assertSame('3 routes', $line);
    }

    #[Test]
    public function translator_givenApplicationContainer_isTheEmptyTranslationFallbackTranslator(): void
    {
        // Arrange & Act
        $translator = app('translator');

        // Assert
        $this->assertInstanceOf(EmptyTranslationFallbackTranslator::class, $translator);
        $this->assertInstanceOf(AiLocaleMessageSelector::class, $translator->getSelector());
        $this->assertSame(config('app.fallback_locale'), $translator->getFallback());
    }

    #[Test]
    public function fromTranslator_givenATranslator_keepsItsLoaderLocaleAndFallback(): void
    {
        // Arrange
        $loader   = new ArrayLoader();
        $original = new Translator($loader, 'de_DE_ai');
        $original->setFallback('en_US');

        // Act
        $translator = EmptyTranslationFallbackTranslator::fromTranslator($original);

        // Assert
        $this->assertSame($loader, $translator->getLoader());
        $this->assertSame('de_DE_ai', $translator->getLocale());
        $this->assertSame('en_US', $translator->getFallback());
    }

    #[Test]
    public function choice_givenApplicationContainerAndAiLocale_selectsTheBaseLocalePluralForm(): void
    {
        // Arrange
        $translator = app('translator');
        $translator->addLines(['ksg_plural_test.routes' => ':count маршрут|:count маршрута|:count маршрутов'], 'ru_RU_ai');

        // Act
        $line = $translator->choice('ksg_plural_test.routes', 5, [], 'ru_RU_ai');

        // Assert
        $this->assertSame('5 маршрутов', $line);
        $this->assertInstanceOf(AiLocaleMessageSelector::class, $translator->getSelector());
    }

    #[Test]
    public function translate_givenAiLocaleWithEmptyTranslation_returnsEnglishTranslation(): void
    {
        // Arrange
        app('translator')->addLines(['npcs.999999101' => 'English Name'], 'en_US');
        app('translator')->addLines(['npcs.999999101' => ''], 'de_DE_ai');
        app()->setLocale('de_DE_ai');

        // Act
        $line = __('npcs.999999101');

        // Assert
        $this->assertSame('English Name', $line);
    }

    #[Test]
    public function get_givenLocaleWithTranslationAndAiSibling_returnsTheLocaleTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling(['name' => 'Priorei'], ['name' => 'Priorat (KI)'], ['name' => 'Priory']);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('Priorei', $line);
    }

    #[Test]
    public function get_givenEmptyTranslationAndAiSibling_returnsTheAiTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling(['name' => ''], ['name' => 'Priorat (KI)'], ['name' => 'Priory']);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('Priorat (KI)', $line);
    }

    #[Test]
    public function get_givenMissingKeyAndAiSibling_returnsTheAiTranslationWithReplacements(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling([], ['title' => 'NSC :name'], ['title' => 'NPC :name']);

        // Act
        $line = $translator->get('dungeons.title', ['name' => 'Kobold']);

        // Assert
        $this->assertSame('NSC Kobold', $line);
    }

    #[Test]
    public function get_givenEmptyTranslationInLocaleAndAiSibling_returnsFallbackTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling(['name' => ''], ['name' => ''], ['name' => 'Priory']);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('Priory', $line);
    }

    #[Test]
    public function get_givenKeyMissingFromLocaleAndAiSibling_returnsFallbackTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling([], [], ['name' => 'Priory']);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('Priory', $line);
    }

    #[Test]
    public function get_givenGroupWithEmptyLinesAndAiSibling_fillsThemFromTheAiLocale(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling(
            ['labels' => ['edit' => 'Bearbeiten (Mensch)', 'save' => '']],
            ['labels' => ['edit' => 'Bearbeiten', 'save' => 'Speichern', 'delete' => 'Löschen']],
            ['labels' => ['edit' => 'Edit', 'save' => 'Save', 'delete' => 'Delete']],
        );

        // Act
        $lines = $translator->get('dungeons.labels');

        // Assert
        $this->assertSame(['edit' => 'Bearbeiten (Mensch)', 'save' => 'Speichern', 'delete' => 'Löschen'], $lines);
    }

    #[Test]
    public function get_givenEmptyTranslationInLocaleWithoutAiSibling_returnsFallbackTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling(['name' => ''], ['name' => 'Priorat (KI)'], ['name' => 'Priory']);
        $translator->setAiLocales([]);

        // Act
        $line = $translator->get('dungeons.name');

        // Assert
        $this->assertSame('Priory', $line);
    }

    #[Test]
    public function get_givenEmptyTranslationInAiLocaleItself_returnsFallbackTranslationNotTheHumanOne(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling(['name' => 'Priorei'], ['name' => ''], ['name' => 'Priory']);

        // Act
        $line = $translator->get('dungeons.name', [], 'de_DE_ai');

        // Assert
        $this->assertSame('Priory', $line);
    }

    #[Test]
    public function choice_givenEmptyTranslationAndAiSibling_returnsTheAiTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling(['routes' => ''], ['routes' => ':count Route|:count Routen'], ['routes' => ':count route|:count routes']);

        // Act
        $line = $translator->choice('dungeons.routes', 3);

        // Assert
        $this->assertSame('3 Routen', $line);
    }

    #[Test]
    public function choice_givenMissingKeyAndAiSibling_returnsTheAiTranslation(): void
    {
        // Arrange
        $translator = $this->createTranslatorWithAiSibling([], ['routes' => ':count Route|:count Routen'], ['routes' => ':count route|:count routes']);

        // Act
        $line = $translator->choice('dungeons.routes', 3);

        // Assert
        $this->assertSame('3 Routen', $line);
    }

    #[Test]
    public function choice_givenKeyMissingFromLocaleAndAiSibling_usesTheFallbackLocalePluralForm(): void
    {
        // Arrange
        $loader = new ArrayLoader();
        $loader->addMessages('en_US', 'dungeons', ['routes' => ':count route|:count routes']);
        $translator = new EmptyTranslationFallbackTranslator($loader, 'ru_RU');
        $translator->setFallback('en_US');
        $translator->setSelector(new AiLocaleMessageSelector());
        $translator->setAiLocales(['ru_RU' => 'ru_RU_ai']);

        // Act
        $line = $translator->choice('dungeons.routes', 5);

        // Assert
        $this->assertSame('5 routes', $line);
    }

    #[Test]
    public function translate_givenApplicationContainerAndHumanLocaleWithEmptyTranslation_returnsTheAiTranslation(): void
    {
        // Arrange
        app('translator')->addLines(['npcs.999999102' => 'English Name'], 'en_US');
        app('translator')->addLines(['npcs.999999102' => 'KI-Name'], 'de_DE_ai');
        app('translator')->addLines(['npcs.999999102' => ''], 'de_DE');
        app()->setLocale('de_DE');

        // Act
        $line = __('npcs.999999102');

        // Assert
        $this->assertSame('KI-Name', $line);
    }

    #[Test]
    public function fromTranslator_givenLanguages_pairsOnlyAiLocalesWithAnExistingHumanLocale(): void
    {
        // Arrange
        $loader = new ArrayLoader();
        $loader->addMessages('de_DE_ai', 'dungeons', ['name' => 'Priorat (KI)']);
        $loader->addMessages('xx_XX_ai', 'dungeons', ['name' => 'Orphan']);
        $loader->addMessages('en_US', 'dungeons', ['name' => 'Priory']);
        $original = new Translator($loader, 'de_DE');
        $original->setFallback('en_US');

        // Act
        $translator = EmptyTranslationFallbackTranslator::fromTranslator($original, [
            ['long' => 'de_DE'],
            ['long' => 'de_DE_ai', 'ai' => true],
            ['long' => 'xx_XX_ai', 'ai' => true],
            ['long' => 'uk_UA'],
            ['long' => 'en_US'],
        ]);

        // Assert
        $this->assertSame('Priorat (KI)', $translator->get('dungeons.name'));
        $this->assertSame('Priory', $translator->get('dungeons.name', [], 'xx_XX'));
        $this->assertSame('Priory', $translator->get('dungeons.name', [], 'uk_UA'));
    }

    /**
     * @param array<string, mixed> $localeLines
     * @param array<string, mixed> $aiLines
     * @param array<string, mixed> $fallbackLines
     */
    private function createTranslatorWithAiSibling(array $localeLines, array $aiLines, array $fallbackLines): EmptyTranslationFallbackTranslator
    {
        $loader = new ArrayLoader();
        $loader->addMessages('de_DE', 'dungeons', $localeLines);
        $loader->addMessages('de_DE_ai', 'dungeons', $aiLines);
        $loader->addMessages('en_US', 'dungeons', $fallbackLines);

        $translator = new EmptyTranslationFallbackTranslator($loader, 'de_DE');
        $translator->setFallback('en_US');
        $translator->setSelector(new AiLocaleMessageSelector());
        $translator->setAiLocales(['de_DE' => 'de_DE_ai']);

        return $translator;
    }

    /**
     * @param array<string, string> $localeLines
     * @param array<string, string> $fallbackLines
     */
    private function createTranslator(array $localeLines, array $fallbackLines): EmptyTranslationFallbackTranslator
    {
        $loader = new ArrayLoader();
        $loader->addMessages('de_DE_ai', 'dungeons', $localeLines);
        $loader->addMessages('en_US', 'dungeons', $fallbackLines);

        $translator = new EmptyTranslationFallbackTranslator($loader, 'de_DE_ai');
        $translator->setFallback('en_US');
        $translator->setSelector(new AiLocaleMessageSelector());

        return $translator;
    }
}
