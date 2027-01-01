<?php

namespace App\Services\Research;

use App\Enums\MembershipStatus;
use App\Models\Notification;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Messages inside the application, in the current organization. Everybody can mute each kind. */
class Notifier
{
    /** kind => [label, only for people with this permission] */
    public const KINDS = [
        'project_member' => ['Added to a project', null],
        'task_assigned' => ['A task was assigned to me', null],
        'review_requested' => ['A report waits for my review', 'reports.approve'],
        'report_reviewed' => ['My report was reviewed', null],
        'result_returned' => ['One of my results was flagged or rejected', null],
        'sample_rejected' => ['The laboratory rejected my sample', null],
        'transfer' => ['A transfer waits for me, or mine was answered', null],
        'custody_reminder' => ['A transfer was not accepted in time, or is late', null],
        'disposal' => ['A disposal waits for my approval, or was decided', null],
        'container_problem' => ['Something is wrong with the custody of a container', null],
        'laboratory_due' => ['A calibration, authorization or accreditation ends soon or is over', null],
        'laboratory_report' => ['A report of a laboratory waits for me, or was answered', null],
        'laboratory_state' => ['A laboratory that my samples are sent to was suspended', null],
        'field_problem' => ['A problem was reported in the field', null],
        'field_decision' => ['Field work waits for my decision, or was decided', null],
        'exceedance' => ['An approved result is above the reference value', 'alerts.view'],
        'qaqc_failed' => ['A QA/QC check failed', 'alerts.view'],
    ];

    /** @param  string  $path  Page of the dashboard, e.g. "/dashboard/tasks" */
    public function send(User $user, string $kind, string $title, string $message, string $path): void
    {
        if (in_array($kind, $user->preferences()->first()?->muted_notifications ?? [], true)) {
            return;
        }

        $user->notifications()->create(['id' => (string) Str::orderedUuid(), 'type' => $kind, 'data' => compact('title', 'message', 'path')]);
    }

    /** Everyone who sees the project and holds the permission of this kind of message. */
    public function sendToProject(Project $project, string $kind, string $title, string $message, string $path, ?User $except = null): void
    {
        foreach ($this->peopleOf($project) as $user) {
            if (! $user->is($except) && ProjectAccess::for($user)->may(self::KINDS[$kind][1])) {
                $this->send($user, $kind, $title, $message, $path);
            }
        }
    }

    /** Members of the project whose membership in the organization is active. @return Collection<int, User> */
    private function peopleOf(Project $project): Collection
    {
        return $project->members()->whereIn('users.id', OrganizationMember::query()->where('status', MembershipStatus::Active)->select('user_id'))->get();
    }

    /** @return array<string, mixed> */
    public static function present(Notification $row): array
    {
        return ['id' => $row->id, 'kind' => $row->type, 'title' => $row->title, 'message' => $row->message, 'path' => $row->data['path'] ?? null,
            'read_at' => $row->read_at?->toIso8601String(), 'created_at' => $row->created_at?->toIso8601String()];
    }
}
