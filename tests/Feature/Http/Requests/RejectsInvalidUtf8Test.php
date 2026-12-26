<?php

namespace Tests\Feature\Http\Requests;

use App\Http\Requests\CreatorProfileFormRequest;
use App\Http\Requests\DungeonRoute\AjaxDungeonRouteSubmitFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteCollectionFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteReplaceByMdtStringFormRequest;
use App\Http\Requests\DungeonRoute\DungeonRouteSubmitFormRequest;
use App\Http\Requests\KillZone\APIKillZoneFormRequest;
use App\Http\Requests\MapIcon\MapIconFormRequest;
use App\Http\Requests\MDT\ImportStringFormRequest;
use App\Http\Requests\ProfileApiTokenFormRequest;
use App\Http\Requests\Tag\APITagFormRequest;
use App\Http\Requests\Tag\APITagUpdateFormRequest;
use App\Http\Requests\Tag\TagFormRequest;
use App\Http\Requests\TeamFormRequest;
use App\Http\Requests\Translation\TranslationSuggestionFormRequest;
use App\Http\Requests\UserReportFormRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Rules')]
#[Group(Tier::FULL)]
final class RejectsInvalidUtf8Test extends PublicTestCase
{
    private const string INVALID_UTF8 = "Some text \xC0\xA7";

    /**
     * @param class-string<FormRequest> $formRequestClass
     */
    #[Test]
    #[DataProvider('rules_givenInvalidUtf8_returnsAnErrorForThatField_Provider')]
    public function rules_givenInvalidUtf8_returnsAnErrorForThatField(string $formRequestClass, string $field): void
    {
        // Arrange
        $formRequest = $this->createFormRequest($formRequestClass);

        // Act
        $errors = $this->validateField($formRequest, $field);

        // Assert
        $this->assertContains(__('rules.valid_utf8_rule.invalid'), $errors);
    }

    /**
     * @return array<string, array{class-string<FormRequest>, string}>
     */
    public static function rules_givenInvalidUtf8_returnsAnErrorForThatField_Provider(): array
    {
        return [
            'MDT string of a new route'       => [ImportStringFormRequest::class, 'import_string'],
            'MDT string that replaces one'    => [DungeonRouteReplaceByMdtStringFormRequest::class, 'import_string'],
            'route title'                     => [DungeonRouteSubmitFormRequest::class, 'dungeon_route_title'],
            'route title from the map editor' => [AjaxDungeonRouteSubmitFormRequest::class, 'dungeon_route_title'],
            'map icon comment'                => [MapIconFormRequest::class, 'comment'],
            'pull description'                => [APIKillZoneFormRequest::class, 'description'],
            'collection name'                 => [DungeonRouteCollectionFormRequest::class, 'name'],
            'collection description'          => [DungeonRouteCollectionFormRequest::class, 'description'],
            'team name'                       => [TeamFormRequest::class, 'name'],
            'team description'                => [TeamFormRequest::class, 'description'],
            'new tag on a route'              => [APITagFormRequest::class, 'name'],
            'changed tag'                     => [APITagUpdateFormRequest::class, 'name'],
            'new tag in the tag manager'      => [TagFormRequest::class, 'tag_name_new'],
            'creator bio'                     => [CreatorProfileFormRequest::class, 'bio'],
            'API token name'                  => [ProfileApiTokenFormRequest::class, 'name'],
            'report message'                  => [UserReportFormRequest::class, 'message'],
            'report category'                 => [UserReportFormRequest::class, 'category'],
            'translation suggestion'          => [TranslationSuggestionFormRequest::class, 'suggestion'],
        ];
    }

    #[Test]
    public function rules_givenAnExistingTeamAndInvalidUtf8_returnsAnErrorForTheName(): void
    {
        // Arrange - the name of an existing team has rules of its own
        $formRequest = $this->createFormRequest(TeamFormRequest::class);
        $route       = new Route('PATCH', 'team/{team}', []);
        $route->bind(Request::create('team/1', 'PATCH'));
        $route->setParameter('team', new Team());
        $formRequest->setRouteResolver(static fn(): Route => $route);

        // Act
        $errors = $this->validateField($formRequest, 'name');

        // Assert
        $this->assertContains(__('rules.valid_utf8_rule.invalid'), $errors);
    }

    /**
     * @param class-string<FormRequest> $formRequestClass
     */
    private function createFormRequest(string $formRequestClass): FormRequest
    {
        $user = User::findOrFail(1);
        $this->actingAs($user);

        $formRequest = new $formRequestClass();
        $formRequest->setContainer(App::getFacadeRoot());
        $formRequest->setUserResolver(static fn(): User => $user);

        return $formRequest;
    }

    /**
     * @return array<int, string>
     */
    private function validateField(FormRequest $formRequest, string $field): array
    {
        $callback = [$formRequest, 'rules'];
        $this->assertIsCallable($callback);

        /** @var array<string, mixed> $rules */
        $rules = App::call($callback);

        return Validator::make([$field => self::INVALID_UTF8], [$field => $rules[$field]])->errors()->all();
    }
}
