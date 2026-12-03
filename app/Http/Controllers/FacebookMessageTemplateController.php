<?php
namespace App\Http\Controllers;

use App\{FacebookMessageTemplate, FacebookPublicationSetting};
use App\Services\FacebookTemplateValidator;
use Illuminate\Http\Request;

class FacebookMessageTemplateController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'permission:manage_facebook']);
    }

    public function index()
    {
        return view('facebook.templates.index', ['templates' => FacebookMessageTemplate::orderBy('name')->paginate(12)]);
    }

    public function create()
    {
        $settings = FacebookPublicationSetting::findOrFail(1);
        return view('facebook.templates.form', ['messageTemplate' => new FacebookMessageTemplate([
            'post_template' => $settings->post_template, 'template' => $settings->template,
        ])]);
    }

    public function edit(int $id)
    {
        return view('facebook.templates.form', ['messageTemplate' => FacebookMessageTemplate::findOrFail($id)]);
    }

    public function show(int $id)
    {
        $template = FacebookMessageTemplate::findOrFail($id);
        return response()->json($template->only(['id', 'name', 'occasion', 'post_template', 'template']))
            ->header('Cache-Control', 'private, no-store');
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100', 'occasion' => 'nullable|string|max:80',
            'post_template' => 'required|string|max:2000', 'template' => 'required|string|max:2000',
        ]);
        app(FacebookTemplateValidator::class)->validate($data['template'], $data['post_template']);
        return $data;
    }

    public function store(Request $request)
    {
        FacebookMessageTemplate::create($this->data($request));
        return redirect()->route('facebook.templates.index')->with('mensaje', 'Plantilla creada. Puedes cargarla desde Publicaciones de Facebook.');
    }

    public function update(int $id, Request $request)
    {
        FacebookMessageTemplate::findOrFail($id)->update($this->data($request));
        return redirect()->route('facebook.templates.index')->with('mensaje', 'Plantilla actualizada. Los horarios que la tengan seleccionada utilizarán el nuevo texto en futuras vistas previas y publicaciones.');
    }

    public function destroy(int $id)
    {
        FacebookMessageTemplate::findOrFail($id)->delete();
        return redirect()->route('facebook.templates.index')->with('mensaje', 'Plantilla eliminada. Los textos ya cargados se conservan.');
    }
}
