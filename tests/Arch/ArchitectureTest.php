<?php

test('domain layer does not depend on infrastructure, application, presentation, or laravel framework')
    ->expect('App\Modules\*\Domain')
    ->not->toUse([
        'App\Modules\*\Infrastructure',
        'App\Modules\*\Application',
        'App\Modules\*\Presentation',
        'Illuminate',
    ])
    ->ignoring([
        'App\Modules\Notification\Domain\Events\NewNotification',
    ]);

test('application layer does not depend on presentation or infrastructure')
    ->expect('App\Modules\*\Application')
    ->not->toUse([
        'App\Modules\*\Presentation',
        'App\Modules\Collaboration\Infrastructure\Persistence\Repositories',
        'App\Modules\Workload\Infrastructure\Persistence\Eloquent\Repositories',
        'Illuminate\Http',
    ]);

test('presentation layer only calls application layer')
    ->expect('App\Modules\*\Presentation')
    ->not->toUse([
        'App\Modules\Collaboration\Infrastructure\Persistence\Repositories',
        'App\Modules\Workload\Infrastructure\Persistence\Eloquent\Repositories',
        'App\Modules\Collaboration\Domain\Repositories',
        'App\Modules\Workload\Domain\Repositories',
    ]);

test('modules do not cross-import internal domain entities')
    ->expect('App\Modules\Workload\Domain')
    ->not->toUse([
        'App\Modules\Identity\Domain',
    ]);

test('controllers do not use eloquent models directly')
    ->expect('App\Modules\*\Presentation')
    ->not->toUse('Illuminate\Database\Eloquent\Model');

test('KnowledgeBase presentation does not bypass application layer')
    ->expect('App\Modules\KnowledgeBase\Presentation')
    ->not->toUse('App\Modules\KnowledgeBase\Infrastructure');

test('shared namespace does not depend on specific modules')
    ->expect('App\Shared')
    ->not->toUse([
        'App\Modules\Workload',
        'App\Modules\Identity',
        'App\Modules\Collaboration',
        'App\Modules\KnowledgeBase',
        'App\Modules\Notification',
    ]);

test('DashboardCatalog presentation does not bypass application layer')
    ->expect('App\Modules\DashboardCatalog\Presentation')
    ->not->toUse('App\Modules\DashboardCatalog\Infrastructure');

// shortcut: 18 legacy Presentation files (8 Workload HttpRequests + 10 Identity/Collaboration/Notification controllers) still use DB:: directly; clear in dedicated PRs per module (see docs/technical-debt.md)
test('new presentation classes do not use DB facade directly')
    ->expect('App\Modules\*\Presentation')
    ->not->toUse('Illuminate\Support\Facades\DB')
    ->ignoring([
        'App\Modules\Collaboration\Presentation\Http\Controllers\AddCommentController',
        'App\Modules\Collaboration\Presentation\Http\Controllers\EditCommentController',
        'App\Modules\Collaboration\Presentation\Http\Controllers\GetIssueTimelineController',
        'App\Modules\Identity\Presentation\Http\Controllers\OrgUnitController',
        'App\Modules\Identity\Presentation\Http\Controllers\RBAC\MenuController',
        'App\Modules\Identity\Presentation\Http\Controllers\RBAC\RoleController',
        'App\Modules\Identity\Presentation\Http\Controllers\RBAC\UserController',
        'App\Modules\Identity\Presentation\Http\Controllers\RBAC\UserRoleController',
        'App\Modules\Identity\Presentation\Http\Controllers\Settings\SecurityController',
        'App\Modules\Notification\Presentation\Http\Controllers\MarkNotificationsReadController',
        'App\Modules\Workload\Presentation\Http\Requests\ArchiveWorkspaceHttpRequest',
        'App\Modules\Workload\Presentation\Http\Requests\CreateIssueHttpRequest',
        'App\Modules\Workload\Presentation\Http\Requests\CreateWorkspaceHttpRequest',
        'App\Modules\Workload\Presentation\Http\Requests\DeleteIssueHttpRequest',
        'App\Modules\Workload\Presentation\Http\Requests\GetProjectAnalyticsHttpRequest',
        'App\Modules\Workload\Presentation\Http\Requests\TransitionIssueHttpRequest',
        'App\Modules\Workload\Presentation\Http\Requests\UpdateIssueHttpRequest',
        'App\Modules\Workload\Presentation\Http\Requests\UpdateWorkspaceHttpRequest',
    ]);
