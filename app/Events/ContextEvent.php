<?php

namespace App\Events;

use App\Logic\Echo\EchoIdentity;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

abstract class ContextEvent implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(protected Model $context, protected User $user)
    {
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, PresenceChannel>
     */
    public function broadcastOn(): array
    {
        $result = [];

        if ($this->context instanceof DungeonRoute) {
            // The public key, never the route key: a route's custom URL can be changed or handed to another
            // route, and a client stays subscribed to the name it was authorized for when it joined
            $result[] = new PresenceChannel(sprintf('%s-route-edit.%s', config('app.type'), $this->context->public_key));
        } elseif ($this->context instanceof LiveSession) {
            $result[] = new PresenceChannel(sprintf('%s-live-session.%s', config('app.type'), $this->context->getRouteKey()));
        } elseif ($this->context instanceof Dungeon) {
            $result[] = new PresenceChannel(sprintf('%s-mapping-version-edit.%s', config('app.type'), $this->context->getRouteKey()));
        }
//        if ($this->context instanceof DungeonRoute) {
//            $presenceChannel = new PresenceChannel('');
//            $presenceChannel->name = sprintf('%s-route-edit.%s', config('app.type'), $this->context->getRouteKey());
//            $result[] = new PresenceChannel($presenceChannel);
//        } else if ($this->context instanceof LiveSession) {
//            $presenceChannel = new PresenceChannel('');
//            $presenceChannel->name = sprintf('%s-live-session.%s', config('app.type'), $this->context->getRouteKey());
//            $result[] = new PresenceChannel($presenceChannel);
//        } else if ($this->context instanceof Dungeon) {
//            $presenceChannel = new PresenceChannel('');
//            $presenceChannel->name = sprintf('%s-mapping-version-edit.%s', config('app.type'), $this->context->getRouteKey());
//            $result[] = new PresenceChannel($presenceChannel);
//        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $echoIdentity = EchoIdentity::forUser($this->user, $this->context);

        return [
            '__name'            => $this->broadcastAs(),
            'context_route_key' => $this->context->getRouteKey(),
            'context_class'     => $this->context::class,
            'user'              => [
                'color'      => $echoIdentity->color,
                'name'       => $echoIdentity->name,
                'public_key' => $this->user->public_key,
            ],
        ];
    }

    abstract public function broadcastAs(): string;
}
