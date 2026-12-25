<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Alias `tenant`. Reads the organization a request works in from the header, checks that
 * the user may enter it, and sets it for this request only.
 *
 * Runs after authentication and before route model binding (bootstrap/app.php), so
 * {sample} and the like are already looked up inside the organization.
 */
class ResolveOrganization
{
    public const HEADER = 'X-Organization-Id';

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $access = $this->access($request);
        OrganizationAccess::remember($request, $access);

        return $this->context->run($access->organization, function () use ($request, $next, $access) {
            $response = $next($request);

            // The body of a stream is written after this method has returned.
            if ($response instanceof StreamedResponse && ($write = $response->getCallback()) !== null) {
                $response->setCallback(fn () => $this->context->run($access->organization, $write));
            }

            return $response;
        });
    }

    private function access(Request $request): OrganizationAccess
    {
        $id = (string) $request->header(self::HEADER);

        if ($id === '') {
            throw new ApiException('Choose an organization first.', 400, errorCode: 'organization_required');
        }

        // An address with another organization than the header would be ambiguous.
        $inRoute = $request->route('organization');
        $organization = preg_match('/^[1-9]\d{0,18}$/', $id) === 1 && ($inRoute === null || $inRoute === $id)
            ? Organization::query()->find($id) : null;
        $access = $organization === null ? null : OrganizationAccess::for($request->user(), $organization);

        if ($access === null || ! $access->isInside()) {
            throw new ApiException('Organization not found.', 404, errorCode: 'organization_not_found');
        }
        if (! $access->mayEnter()) {
            throw new ApiException('This organization is suspended. Please contact your MetalIndex administrator.', 403, errorCode: 'organization_suspended');
        }
        if ($access->support !== null && ! $request->isMethodSafe()) {
            throw new ApiException('You are visiting this organization as an administrator, so you can only read.', 403, errorCode: 'support_read_only');
        }

        return $access;
    }
}
