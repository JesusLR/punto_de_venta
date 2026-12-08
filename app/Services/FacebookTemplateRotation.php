<?php
namespace App\Services;

use App\{FacebookMessageTemplate, FacebookPublication, FacebookPublicationSetting, FacebookPublicationSlot};
use Carbon\Carbon;

class FacebookTemplateRotation
{
    public function settings(FacebookPublicationSlot $slot, ?FacebookPublication $publication = null): FacebookPublicationSetting
    {
        $settings = FacebookPublicationSetting::findOrFail(1);
        if ($publication && $publication->snapshot_template !== null) {
            $settings->template = $publication->snapshot_template;
            $settings->post_template = $publication->snapshot_post_template;
            return $settings;
        }
        $ids = array_values(array_unique(array_map('intval', $slot->template_ids ?? [])));
        $templates = FacebookMessageTemplate::whereIn('id', $ids)->get()->keyBy('id');
        $ids = array_values(array_filter($ids, function ($id) use ($templates) { return $templates->has($id); }));
        if (!$ids) return app(FacebookEditorialCalendar::class)->settings($slot,$settings);
        $day = Carbon::parse('2026-01-01', 'America/Mexico_City')->diffInDays(Carbon::now('America/Mexico_City')->startOfDay());
        $template = $templates[$ids[($day + (int) $slot->id - 1) % count($ids)]];
        $settings->template = $template->template;
        $settings->post_template = $template->post_template;
        $settings->setAttribute('selected_template_id', $template->id);
        return app(FacebookEditorialCalendar::class)->settings($slot,$settings);
    }

    public function snapshot(FacebookPublicationSetting $settings): array
    {
        if (!$settings->getAttribute('selected_template_id')) return [];
        return ['message_template_id' => $settings->getAttribute('selected_template_id'),
            'snapshot_template' => $settings->template, 'snapshot_post_template' => $settings->post_template];
    }
}
