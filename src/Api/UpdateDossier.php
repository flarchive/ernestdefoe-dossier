<?php

namespace ErnestDefoe\Dossier\Api;

use Carbon\Carbon;
use ErnestDefoe\Dossier\Dossier;
use ErnestDefoe\Dossier\Event\Saved;
use ErnestDefoe\Dossier\Fields\FieldValues;
use ErnestDefoe\Dossier\FinishedBuilds;
use ErnestDefoe\Dossier\Input;
use ErnestDefoe\Dossier\Layout;
use ErnestDefoe\Dossier\Presenter;
use ErnestDefoe\Dossier\Reach;
use ErnestDefoe\Dossier\Settings;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** PATCH /api/dossiers/{id}: About, open-to chips, section visibility, pinned builds, hidden Syllabus certificates and custom field answers. */
class UpdateDossier extends Controller
{
    public function __construct(Presenter $presenter, protected Input $input, protected Settings $settings, protected FinishedBuilds $builds, protected Dispatcher $events, protected Reach $reach, protected FieldValues $fieldValues, protected Layout $layout)
    {
        parent::__construct($presenter);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        [$actor, $owner] = $this->editable($request);
        $body = $this->body($request);
        $changes = $this->input->about($body, array_column($this->settings->openTo(), 'id'));

        $dossier = Dossier::query()->find($owner->id) ?? new Dossier();
        $dossier->user_id = $owner->id;

        if (isset($changes['visibility'])) {
            $changes['visibility'] = $changes['visibility'] + ($dossier->visibility ?? []);
        }

        // Pins sent are checked against Garage; pins kept are checked again on every save, so stale ones drop out.
        // Without Garage they are left as they are, for when it comes back.
        $pins = array_key_exists('pinnedBuilds', $body) ? $this->input->ids($body['pinnedBuilds'], 'pinnedBuilds', $this->settings->pinLimit()) : $dossier->pinned_builds;
        if ($pins !== null && $this->builds->available()) {
            $changes['pinned_builds'] = $this->builds->pinnable($owner, $actor, array_slice($pins, 0, $this->settings->pinLimit())) ?: null;
        }

        // Hiding a certificate only lists its code here; Syllabus keeps the certificate. One code
        // at a time, merged here: an editor who sees fewer certificates can't un-hide the others.
        if (array_key_exists('certificate', $body)) {
            [$code, $hide] = $this->input->certificateToggle($body['certificate'], 'certificate');
            $codes = array_values(array_diff($dossier->hidden_certificates ?? [], [$code]));
            $changes['hidden_certificates'] = ($hide ? [...$codes, $code] : $codes) ?: null;

            if (count($changes['hidden_certificates'] ?? []) > 100) {
                $this->input->fail('certificate', 'too_many', ['max' => 100]);
            }
        }

        // The member's own order of the main column, when the admin lets members reorder: the admin's items only, each once.
        if (array_key_exists('order', $body)) {
            if (! $this->layout->zones()['memberReorder']) {
                $this->input->fail('order', 'invalid_order');
            }
            $order = is_array($body['order']) ? array_values(array_unique(array_filter($body['order'], 'is_string'))) : [];
            if (array_diff($order, $this->layout->mainIds())) {
                $this->input->fail('order', 'invalid_order');
            }
            $changes['layout'] = $order ?: null;
        }

        // Custom field answers ({key: value}) and the member's narrower levels ({key: level}): all checked
        // before anything is stored, so a field the actor may not edit refuses the whole save.
        if (isset($body['fields']) || isset($body['fieldVisibility'])) {
            $this->fieldValues->save($owner, $actor, is_array($body['fields'] ?? null) ? $body['fields'] : [], is_array($body['fieldVisibility'] ?? null) ? $body['fieldVisibility'] : []);
        }

        foreach ($changes as $key => $value) {
            $dossier->setAttribute($key, $value);
        }

        $dossier->updated_at = Carbon::now();
        $dossier->save();
        $this->reach->refresh($owner);
        $this->events->dispatch(new Saved($owner, $actor));

        return $this->respond($owner, $actor);
    }
}
