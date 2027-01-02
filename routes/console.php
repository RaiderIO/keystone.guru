<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

$debug   = config('app.debug');
$appType = config('app.type');

$commands = [];

// withoutOverlapping() expires in minutes. A killed container leaves its lock behind until then, and a lock shorter than the
// interval never stops the next run: up to hourly take about 1.5 times the interval, above that just outlast the run.

$commands[] = Schedule::command('combatlog:detectstaledata')->hourly()->withoutOverlapping(90);
$commands[] = Schedule::command('combatlog:pruneparsedlogs')->daily();
$commands[] = Schedule::command('combatlog:pruneencounterobservations')->daily();
$commands[] = Schedule::command('combatlog:pruneworthobservations')->daily();
$commands[] = Schedule::command('combatlog:buildwalkgraphs')->dailyAt('04:00')->withoutOverlapping(60);
$commands[] = Schedule::command('combatlog:buildencountermechanics')->dailyAt('04:30')->withoutOverlapping(60);
$commands[] = Schedule::command('combatlog:buildnpcworthmetrics')->dailyAt('05:05')->withoutOverlapping(60);
$commands[] = Schedule::command('combatlog:pruneenemyresolutions')->daily();
if (in_array($appType, [
    'staging',
    'production',
])) {
    $commands[] = Schedule::command('combatlog:pollruns')->hourly()->withoutOverlapping(90)->onOneServer();
    // Ten past the hour: late enough that the jobs combatlog:pollruns dispatched at the top of the
    // previous hour have run and recorded their outcome, and it is the previous hour it reports on.
    $commands[] = Schedule::command('combatlog:reportpollinghealth')->hourlyAt(10);
}

$commands[] = Schedule::command('dungeonroute:updatepopularity')->hourly();
$commands[] = Schedule::command('dungeonroute:updaterating')->everyFifteenMinutes();

$commands[] = Schedule::command('dungeonroute:deleteexpired')->hourly()->withoutOverlapping(90);
$commands[] = Schedule::command('dungeonroute:publishscheduled')->everyFiveMinutes();
$commands[] = Schedule::command('dungeonroute:touch', ['teamId' => config('keystoneguru.raider_io.team_id')])->weeklyOn(3, '0');

$commands[] = Schedule::command('notification:scanroutechanges')->everyThirtyMinutes();

// If thumbnails are needed locally, move this command
if (!app()->environment('local')) {
    $commands[] = Schedule::command('dungeonroute:refreshoutdatedthumbnails')->everyFifteenMinutes()->withoutOverlapping(25);
}

$commands[] = Schedule::command('affixgroupeasetiers:refresh')->cron('0 */8 * * *')->withoutOverlapping(60); // Every 8 hours

// https://laravel.com/docs/8.x/horizon
if (app()->environment('local', 'testing')) {
    $commands[] = Schedule::command('horizon:snapshot')->everyFiveMinutes();
}

if ($appType === 'production') {
    $commands[] = Schedule::command('scheduler:telemetry')->everyFiveMinutes()->withoutOverlapping(8);
    // S3 publishes the upload bucket's storage metrics once a day, some hours after midnight UTC
    $commands[] = Schedule::command('scheduler:telemetrydaily')->dailyAt('08:00')->withoutOverlapping(60);
}

// https://laravel.com/docs/8.x/telescope#data-pruning
$commands[] = Schedule::command('telescope:prune --hours=48')->daily();

$commands[] = Schedule::command('page-views:prune')->daily();

$commands[] = Schedule::command('telemetry:prune')->daily();

$commands[] = Schedule::command('notifications:prune')->daily();

// Only production's suggestions are pulled into the committed lang files; elsewhere the cursor would not match.
if ($appType === 'production') {
    $commands[] = Schedule::command('translation:prunesuggestions')->daily();
}

// The best timed Mythic+ runs and the score of linked characters. Every four hours for Patreon subscribers, with the daily
// pass over everyone as one of their six
$commands[] = Schedule::command('raiderio:refreshbestruns')->dailyAt('06:15');
$commands[] = Schedule::command('raiderio:refreshbestruns --patrons')->cron('15 2,10,14,18,22 * * *');

// Refresh any membership status - if they're unsubbed, revoke their access. If they're subbed, add access
$commands[] = Schedule::command('patreon:refreshmembers')->hourly()->withoutOverlapping(90);

// We don't want the cache when we're debugging to ensure fresh data every time
if (!$debug) {
    $commands[] = Schedule::command('discover:cache')->everyTwoHours();
    $commands[] = Schedule::command('keystoneguru:view cache')->everyTenMinutes();
}

// Ensure redis remains healthy
$commands[] = Schedule::command('redis:clearidlekeys')->everyFifteenMinutes();

// Aggregate all metrics so they're nice and snappy to load
$commands[] = Schedule::command('metric:aggregate')->everyFiveMinutes();
$commands[] = Schedule::command('metric:savepending')->everyMinute();

// Cleanup the generated custom thumbnails
$commands[] = Schedule::command('thumbnail:deleteexpiredjobs')->everyFifteenMinutes()->withoutOverlapping(25);

// Thumbnails of routes nobody edits or looks at are deleted and rendered again if the route is ever displayed.
// The stored files live on the production disk, so skip it locally.
if (!app()->environment('local')) {
    $commands[] = Schedule::command('thumbnail:expireinactive')->hourly()->withoutOverlapping(90)->onOneServer();
}

// Cleanup relation data for expired live sessions
$commands[] = Schedule::command('livesession:cleanup-expired')->hourly()->withoutOverlapping(90)->onOneServer();

// Keep the wide hero-band thumbnails fresh for the routes shown as heroes on the discovery pages.
// Rendering needs headless chrome, so skip it locally like the other thumbnail refreshers.
if (!app()->environment('local')) {
    $commands[] = Schedule::command('thumbnail:ensureheroes')->hourly()->withoutOverlapping(90);
}

// A game patch is a trigger for a manual re-import (#4021), not a release - files a GitHub issue when
// it fires. Only production runs it: staging isn't guaranteed to have a cron running it in the future,
// and there's no need for both environments to check and potentially file the same issue.
if ($appType === 'production') {
    $commands[] = Schedule::command('wagotools:checkforspelldescriptionpatch')->daily()->withoutOverlapping(60);
}

// PID 1's stdout is used to ensure that the output is always logged, even when running in a Docker
// container. When the scheduler runs as a non-root user (local dev cron runs it as ksg, #3414) it
// cannot open /proc/1/fd/1 (owned by root), so fall back to the process's own stdout — the local
// cron.d entry already appends that to /var/log/cron.log, which PID 1 tails to Docker's stdout.
$schedulerOutputPath = is_writable('/proc/1/fd/1') ? '/proc/1/fd/1' : '/dev/stdout';

foreach ($commands as $command) {
    $command->appendOutputTo($schedulerOutputPath);
}
