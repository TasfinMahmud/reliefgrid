<?php

namespace App\Http\Controllers;

use App\Enums\DamageGrade;
use App\Http\Requests\Damage\AddPhotosDamageAssessmentRequest;
use App\Http\Requests\Damage\StoreDamageAssessmentRequest;
use App\Http\Requests\Damage\UpdateDamageAssessmentRequest;
use App\Models\Block;
use App\Models\DamageAssessment;
use App\Models\DamagePhoto;
use App\Models\Household;
use App\Models\ShelterRepairRequest;
use App\Services\DamageGradingService;
use App\Support\EvidencePhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Feature 13 – damage assessments: list by grade and block, record with photos, finalise.
 */
class DamageAssessmentController extends Controller
{
    public function __construct(private readonly DamageGradingService $grading) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DamageAssessment::class);
        $assessments = DamageAssessment::with(['block', 'household', 'assessor', 'photos'])
            ->when($request->filled('grade'), fn ($q) => $q->where('grade', $request->string('grade')))
            ->when($request->filled('block'), fn ($q) => $q->where('block_id', $request->integer('block')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->orderByRaw("CASE grade WHEN 'destroyed' THEN 0 WHEN 'major' THEN 1 WHEN 'moderate' THEN 2 ELSE 3 END")
            ->orderByDesc('assessed_at')->paginate(20)->withQueryString();
        $final = DamageAssessment::final();

        return view('damage.index', [
            'assessments' => $assessments,
            'counts' => collect(DamageGrade::cases())->mapWithKeys(fn ($g) => [$g->value => (clone $final)->where('grade', $g->value)->count()]),
            'drafts' => DamageAssessment::where('status', 'draft')->count(),
            'byBlock' => $this->grading->byBlock(),
            'grades' => DamageGrade::cases(),
            'blocks' => Block::orderBy('code')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', DamageAssessment::class);
        $repair = $request->filled('repair') ? ShelterRepairRequest::with('household')->find($request->integer('repair')) : null;
        $household = $request->filled('household_id') ? Household::find($request->integer('household_id')) : $repair?->household;

        return view('damage.create', $this->formData() + [
            'repair' => $repair,
            'household' => $household,
            'blockId' => old('block_id', $household?->block_id ?? $repair?->block_id),
        ]);
    }

    public function store(StoreDamageAssessmentRequest $request): RedirectResponse
    {
        $this->authorize('create', DamageAssessment::class);
        $data = $request->validated();
        if (! empty($data['household_code'])) {
            $household = Household::where('code', strtoupper(trim($data['household_code'])))->first();
            if (! $household) {
                return back()->withInput()->withErrors(['household_code' => 'No household with this code.']);
            }
            $data['household_id'] = $household->id;
        }
        $assessment = $this->grading->create($data, $request->file('photos', []), $request->user());

        return redirect()->route('damage.show', $assessment)->with('success', "{$assessment->code} graded {$assessment->grade->label()} ({$assessment->score}/100). Check the photos and finalise.");
    }

    public function show(DamageAssessment $assessment): View
    {
        $this->authorize('view', $assessment);
        $assessment->load(['block', 'household', 'repairRequest', 'assessor', 'photos.uploader']);

        return view('damage.show', $this->formData() + ['assessment' => $assessment]);
    }

    public function update(UpdateDamageAssessmentRequest $request, DamageAssessment $assessment): RedirectResponse
    {
        $this->authorize('update', $assessment);
        $this->grading->update($assessment, $request->validated(), $request->user());

        return redirect()->route('damage.show', $assessment)->with('success', "Re-graded: {$assessment->grade->label()} ({$assessment->score}/100).");
    }

    public function addPhotos(AddPhotosDamageAssessmentRequest $request, DamageAssessment $assessment): RedirectResponse
    {
        $this->authorize('update', $assessment);
        $request->validated();
        $this->grading->addPhotos($assessment, $request->file('photos', []), $request->user());

        return redirect()->route('damage.show', $assessment)->with('success', 'Photo(s) added.');
    }

    /** A photo is evidence about a household: it is served here, after the policy check, and not from a public folder. */
    public function photo(DamageAssessment $assessment, DamagePhoto $photo): StreamedResponse
    {
        $this->authorize('view', $assessment);
        abort_unless($photo->damage_assessment_id === $assessment->id, 404);

        return EvidencePhotos::response($photo->path, $photo->original_name);
    }

    public function finalise(Request $request, DamageAssessment $assessment): RedirectResponse
    {
        $this->authorize('finalise', $assessment);
        $this->grading->finalise($assessment, $request->user());
        $message = "{$assessment->code} is final: {$assessment->grade->label()}.";
        if ($assessment->repairRequest) {
            $message .= " Repair request {$assessment->repairRequest->code} severity set to ".ucfirst($assessment->repairRequest->severity).'.';
        }

        return redirect()->route('damage.show', $assessment)->with('success', $message);
    }

    /** @return array<string,mixed> */
    private function formData(): array
    {
        return [
            'causes' => DamageAssessment::CAUSES,
            'floors' => DamageAssessment::FLOOR,
            'structures' => DamageAssessment::STRUCTURE,
            'waters' => DamageAssessment::WATER,
            'exposures' => DamageAssessment::EXPOSURE,
            'blocks' => Block::orderBy('code')->get(),
        ];
    }
}
