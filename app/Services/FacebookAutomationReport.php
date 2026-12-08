<?php
namespace App\Services;

use App\FacebookPublication;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FacebookAutomationReport
{
    public function summary(Carbon $start, Carbon $end): array
    {
        $rows = FacebookPublication::where('created_at','>=',$start)->where('created_at','<',$end)
            ->whereNotIn('status',['draft'])->get();
        $published = FacebookPublication::where('status','published')->where('published_at','>=',$start)
            ->where('published_at','<',$end)->with('items')->get();
        $products=[];
        foreach ($published as $row) {
            $items=$row->items->isNotEmpty() ? $row->items : collect([$row]);
            foreach ($items as $item) {
                if (!$item->product_id) continue;
                $id=$item->product_id;
                if (!isset($products[$id])) $products[$id]=['name'=>$item->product_name ?: 'Producto #'.$id,'count'=>0];
                $products[$id]['count']++;
            }
        }
        usort($products,function ($a,$b) { return $b['count'] <=> $a['count']; });
        return ['start'=>$start->copy()->timezone('America/Mexico_City')->toDateString(),
            'end'=>$end->copy()->subSecond()->timezone('America/Mexico_City')->toDateString(),
            'published'=>$published->count(),'failed'=>$rows->where('status','failed')->count(),
            'skipped'=>$rows->where('status','skipped')->count(),'uncertain'=>$rows->where('status','uncertain')->count(),
            'simulated'=>$rows->where('status','simulated')->count(),'products'=>array_slice($products,0,10)];
    }

    public function alerts(): array
    {
        return [];
    }

    public function save(string $key, array $payload): void
    {
        DB::table('facebook_automation_reports')->updateOrInsert(['report_key'=>$key],
            ['payload'=>json_encode($payload),'created_at'=>now(),'updated_at'=>now()]);
    }

    public function notifications(): array
    {
        return [];
    }
}
