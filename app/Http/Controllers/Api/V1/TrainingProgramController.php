<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RegistrationStatus;
use App\Enums\TrainingStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\TrainingProgramResource;
use App\Http\Resources\TrainingRegistrationResource;
use App\Models\TrainingProgram;
use App\Models\TrainingRegistration;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TrainingProgramController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly NotificationService $notifications,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = TrainingProgram::query()
            ->with('creator')
            ->withCount([
                'registrations as active_registrations_count' => fn ($q) => $q->whereIn('status', [
                    RegistrationStatus::Registered->value,
                    RegistrationStatus::Attended->value,
                ]),
            ])
            ->orderBy('schedule_start');

        if ($user->isEntrepreneur()) {
            $query->whereIn('status', [TrainingStatus::Published->value, TrainingStatus::Completed->value]);
        } elseif ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        $programs = $query->paginate(min(max((int) $request->query('per_page', 15), 1), 50));

        $myRegistrations = TrainingRegistration::where('user_id', $user->id)
            ->whereIn('training_program_id', $programs->pluck('id'))
            ->get()
            ->keyBy('training_program_id');

        $programs->getCollection()->transform(function (TrainingProgram $program) use ($myRegistrations) {
            $program->my_registration = $myRegistrations->get($program->id);
            return $program;
        });

        return TrainingProgramResource::collection($programs)->response();
    }

    public function myRegistrations(Request $request): JsonResponse
    {
        $registrations = TrainingRegistration::query()
            ->where('user_id', $request->user()->id)
            ->with('trainingProgram')
            ->latest('registered_at')
            ->get();

        return response()->json([
            'data' => TrainingRegistrationResource::collection($registrations),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:180'],
            'description' => ['required', 'string', 'min:15', 'max:3000'],
            'trainer_name' => ['nullable', 'string', 'max:140'],
            'location' => ['required', 'string', 'min:3', 'max:180'],
            'schedule_start' => ['required', 'date'],
            'schedule_end' => ['required', 'date', 'after:schedule_start'],
            'capacity' => ['required', 'integer', 'min:1', 'max:1000'],
            'status' => ['sometimes', 'string', Rule::in(TrainingStatus::values())],
        ]);

        $program = TrainingProgram::create([
            ...$validated,
            'created_by' => $request->user()->id,
            'status' => $validated['status'] ?? TrainingStatus::Published->value,
        ]);

        if ($program->status === TrainingStatus::Published) {
            $entrepreneurs = User::where('role', UserRole::Entrepreneur->value)
                ->where('is_active', true)
                ->pluck('id');

            $this->notifications->notifyMany(
                recipients: $entrepreneurs,
                type: 'training_announced',
                title: "New Training Program: {$program->title}",
                message: "Scheduled on {$program->schedule_start->format('M d, Y g:i A')} at {$program->location}. Registration is now open.",
                actionUrl: '/entrepreneur/trainings',
                data: ['training_program_id' => $program->id],
            );
        }

        $this->activityLog->log(
            action: 'training.created',
            description: "Created training program '{$program->title}'.",
            actor: $request->user(),
            subject: $program,
            request: $request,
        );

        $program->load('creator');
        $program->active_registrations_count = 0;

        return response()->json([
            'message' => 'Training program created.',
            'data' => new TrainingProgramResource($program),
        ], 201);
    }

    public function update(Request $request, TrainingProgram $training): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'min:5', 'max:180'],
            'description' => ['sometimes', 'required', 'string', 'min:15', 'max:3000'],
            'trainer_name' => ['nullable', 'string', 'max:140'],
            'location' => ['sometimes', 'required', 'string', 'min:3', 'max:180'],
            'schedule_start' => ['sometimes', 'required', 'date'],
            'schedule_end' => ['sometimes', 'required', 'date', 'after:schedule_start'],
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
            'status' => ['sometimes', 'string', Rule::in(TrainingStatus::values())],
        ]);

        $training->update($validated);
        $training->load('creator');
        $training->loadCount([
            'registrations as active_registrations_count' => fn ($q) => $q->whereIn('status', [
                RegistrationStatus::Registered->value,
                RegistrationStatus::Attended->value,
            ]),
        ]);

        $this->activityLog->log(
            action: 'training.updated',
            description: "Updated training program '{$training->title}'.",
            actor: $request->user(),
            subject: $training,
            request: $request,
        );

        return response()->json([
            'message' => 'Training program updated.',
            'data' => new TrainingProgramResource($training),
        ]);
    }

    public function destroy(Request $request, TrainingProgram $training): JsonResponse
    {
        $title = $training->title;
        $training->delete();

        $this->activityLog->log(
            action: 'training.deleted',
            description: "Deleted training program '{$title}'.",
            actor: $request->user(),
            subject: $training,
            request: $request,
        );

        return response()->json(['message' => 'Training program deleted.']);
    }

    public function register(Request $request, TrainingProgram $training): JsonResponse
    {
        if ($training->status !== TrainingStatus::Published) {
            return response()->json(['message' => 'Registration is only open for published training programs.'], 422);
        }

        $activeCount = $training->registrations()
            ->whereIn('status', [RegistrationStatus::Registered->value, RegistrationStatus::Attended->value])
            ->count();

        $existing = TrainingRegistration::where('training_program_id', $training->id)
            ->where('user_id', $request->user()->id)
            ->first();

        if ($existing && $existing->status !== RegistrationStatus::Cancelled) {
            return response()->json(['message' => 'You are already registered for this training program.'], 422);
        }

        if ($activeCount >= $training->capacity) {
            return response()->json(['message' => 'This training program has reached full capacity.'], 422);
        }

        $registration = TrainingRegistration::updateOrCreate(
            ['training_program_id' => $training->id, 'user_id' => $request->user()->id],
            ['status' => RegistrationStatus::Registered, 'registered_at' => now()],
        );

        $registration->load('trainingProgram');

        return response()->json([
            'message' => 'Successfully registered for the training program.',
            'data' => new TrainingRegistrationResource($registration),
        ], 201);
    }

    public function cancelRegistration(Request $request, TrainingProgram $training): JsonResponse
    {
        $registration = TrainingRegistration::where('training_program_id', $training->id)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $registration) {
            return response()->json(['message' => 'Registration record not found.'], 404);
        }

        $registration->update(['status' => RegistrationStatus::Cancelled]);

        return response()->json(['message' => 'Training registration cancelled.']);
    }

    public function registrations(TrainingProgram $training): JsonResponse
    {
        $registrations = $training->registrations()
            ->with('user.entrepreneurProfile')
            ->orderBy('registered_at')
            ->get();

        return response()->json([
            'data' => TrainingRegistrationResource::collection($registrations),
        ]);
    }

    public function updateAttendance(Request $request, TrainingProgram $training, TrainingRegistration $registration): JsonResponse
    {
        if ($registration->training_program_id !== $training->id) {
            return response()->json(['message' => 'Registration does not match this training program.'], 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(RegistrationStatus::values())],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $registration->update([
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? $registration->notes,
            'attendance_marked_at' => in_array($validated['status'], [RegistrationStatus::Attended->value, RegistrationStatus::Absent->value], true)
                ? now()
                : $registration->attendance_marked_at,
        ]);

        $this->notifications->notify(
            recipient: $registration->user_id,
            type: 'training_attendance',
            title: "Training Attendance Updated: {$training->title}",
            message: "Your attendance status has been marked as ".ucfirst($validated['status']).'.',
            actionUrl: '/entrepreneur/trainings',
            data: ['training_program_id' => $training->id, 'status' => $validated['status']],
        );

        $registration->load('user.entrepreneurProfile');

        return response()->json([
            'message' => 'Attendance updated.',
            'data' => new TrainingRegistrationResource($registration),
        ]);
    }
}
