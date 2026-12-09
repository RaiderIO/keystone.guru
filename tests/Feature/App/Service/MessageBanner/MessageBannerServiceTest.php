<?php

namespace Tests\Feature\App\Service\MessageBanner;

use App\Service\MessageBanner\MessageBannerServiceInterface;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('MessageBannerService')]
final class MessageBannerServiceTest extends PublicTestCase
{
    #[Test]
    public function setMessage_givenMessage_returnsTrueAndStoresIt(): void
    {
        // Arrange
        $service  = app(MessageBannerServiceInterface::class);
        $original = $service->getMessage();

        try {
            // Act
            $result = $service->setMessage('Scheduled maintenance tonight');

            // Assert
            $this->assertTrue($result);
            $this->assertSame('Scheduled maintenance tonight', Cache::get('message_banner'));
            $this->assertSame('Scheduled maintenance tonight', $service->getMessage());
        } finally {
            $service->setMessage($original);
        }
    }

    #[Test]
    public function setMessage_givenNull_returnsTrueAndClearsThePreviousMessage(): void
    {
        // Arrange
        $service  = app(MessageBannerServiceInterface::class);
        $original = $service->getMessage();
        Cache::set('message_banner', 'An older banner');

        try {
            // Act
            $result = $service->setMessage(null);

            // Assert
            $this->assertTrue($result);
            $this->assertNull($service->getMessage());
        } finally {
            $service->setMessage($original);
        }
    }
}
