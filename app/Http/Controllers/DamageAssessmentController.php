<?php

namespace App\Http\Controllers;

use App\Enums\DamageGrade;
use App\Models\Block;
use App\Models\DamageAssessment;
use App\Models\Household;
use App\Models\ShelterRepairRequest;
use App\Services\DamageGradingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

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

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', DamageAssessment::class);
        $data = $request->validate($this->rules() + [
            'household_code' => ['nullable', 'string', 'max:20'],
            'shelter_repair_request_id' => ['nullable', 'integer', 'exists:shelter_repair_requests,id'],
            'block_id' => ['nullable', 'integer', 'exists:blocks,id'],
            'photos' => ['required', 'array', 'min:1', 'max:'.config('damage.max_photos')],
            'photos.*' => ['image', 'max:'.config('damage.photo_max_kb')],
        ], ['photos.required' => 'Add at least one photo of the damage.']);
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

    public function update(Request $request, DamageAssessment $assessment): RedirectResponse
    {
        $this->authorize('update', $assessment);
        $this->grading->update($assessment, $request->validate($this->rules()), $request->user());

        return redirect()->route('damage.show', $assessment)->with('success', "Re-graded: {$assessment->grade->label()} ({$assessment->score}/100).");
    }

    public function addPhotos(Request $request, DamageAssessment $assessment): RedirectResponse
    {
        $this->authorize('update', $assessment);
        $request->validate(['photos' => ['required', 'array', 'min:1'], 'photos.*' => ['image', 'max:'.config('damage.photo_max_kb')]]);
        $this->grading->addPhotos($assessment, $request->file('photos', []), $request->user());

        return redirect()->route('damage.show', $assessment)->with('success', 'Photo(s) added.');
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

    /** @return array<string, array> */
    private function rules(): array
    {
        return [
            'cause' => ['required', Rule::in(array_keys(DamageAssessment::CAUSES))],
            'damaged_on' => ['nullable', 'date', 'before_or_equal:today'],
            'shelter_number' => ['nullable', 'string', 'max:30'],
            'roof_damage_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'wall_damage_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'floor' => ['required', Rule::in(array_keys(DamageAssessment::FLOOR))],
            'structure' => ['required', Rule::in(array_keys(DamageAssessment::STRUCTURE))],
            'water' => ['required', Rule::in(array_keys(DamageAssessment::WATER))],
            'exposure' => ['required', Rule::in(array_keys(DamageAssessment::EXPOSURE))],
            'occupied' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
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
