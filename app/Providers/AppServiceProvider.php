<?php

namespace App\Providers;

use App\Modules\Workload\Application\Services\WorkloadAccessChecker;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! app()->isProduction());
        $this->configureDefaults();

        $this->app->terminating(static function (): void {
            WorkloadAccessChecker::flushRequestCache();
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );

        Gate::define('manage-rbac', function ($user) {
            return DB::table('user_roles')
                ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                ->where('user_roles.user_id', $user->id)
                ->whereRaw('LOWER(roles.name) = ?', ['superadmin'])
                ->exists();
        });

        foreach (['view', 'export'] as $action) {
            Gate::define("audit.{$action}", function (Authenticatable $user) use ($action): bool {
                if (Gate::forUser($user)->allows('manage-rbac')) {
                    return true;
                }

                return method_exists($user, 'hasPermissionInAnyContext')
                    && $user->hasPermissionInAnyContext("audit:{$action}");
            });
        }

        foreach (['view', 'export'] as $action) {
            Gate::define("reports.{$action}", function (Authenticatable $user) use ($action): bool {
                if (Gate::forUser($user)->allows('manage-rbac')) {
                    return true;
                }

                return method_exists($user, 'hasPermissionInAnyContext')
                    && $user->hasPermissionInAnyContext("reports:{$action}");
            });
        }

        Gate::define('workspaces.view', function (Authenticatable $user): bool {
            $userId = $user->getAuthIdentifier();
            if (! is_int($userId) && ! is_string($userId)) {
                return false;
            }

            return WorkloadAccessChecker::isSuperAdmin($userId)
                || WorkloadAccessChecker::hasPermissionInAnyScope($userId, ['workspaces:view', 'projects:view'])
                || WorkloadAccessChecker::hasAnyWorkspaceOrProjectMembership($userId);
        });

        RateLimiter::for('api', function (Request $request) {
            if (app()->environment('local', 'testing')) {
                return Limit::none();
            }

            return Limit::perMinute(300)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('exports', function (Request $request) {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinute(6)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('imports', function (Request $request) {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinute(3)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('search', function (Request $request) {
            if (app()->environment('local')) {
                return Limit::none();
            }

            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        if (! app()->environment('testing')) {
            DB::whenQueryingForLongerThan(500, function (Connection $connection, QueryExecuted $event): void {
                Log::warning('Slow query detected', [
                    'connection' => $connection->getName(),
                    'time_ms' => $event->time,
                    'sql' => $event->sql,
                ]);
            });
        }
    }
}
