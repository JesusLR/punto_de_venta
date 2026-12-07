<?php
namespace App\Services;
use App\HomepageSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;
class TypebotClient
{
    public function configuration(): array
    {
        return [
            'enabled' => HomepageSetting::getValue('wa_typebot_enabled', '0') === '1',
            'host' => rtrim((string) HomepageSetting::getValue('wa_typebot_host', ''), '/'),
            'public_id' => (string) HomepageSetting::getValue('wa_typebot_public_id', ''),
            'trigger' => (string) HomepageSetting::getValue('wa_typebot_trigger', 'JOYERIA'),
            'timeout' => (int) HomepageSetting::getValue('wa_typebot_timeout', '30'),
        ];
    }
    public static function validHost($url): bool
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) return false;
        $u = parse_url($url); $host = strtolower($u['host'] ?? '');
        return ($u['scheme'] ?? '') === 'https' && $host && !isset($u['user']) && !isset($u['pass'])
            && !isset($u['query']) && !isset($u['fragment']) && empty(trim($u['path'] ?? '', '/'))
            && (!isset($u['port']) || $u['port'] === 443)
            && strpos($host, '.') !== false && !preg_match('/(?:^localhost$|\.local$|\.internal$|\.localhost$)/', $host)
            && (!filter_var($host, FILTER_VALIDATE_IP) || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }
    public function turn(?string $sessionId, string $text, array $variables = []): array
    {
        $c = $this->configuration();
        if (!self::validHost($c['host']) || !preg_match('/^[a-zA-Z0-9_-]{1,150}$/D', $c['public_id'])) throw new RuntimeException('Typebot is not configured');
        if ($sessionId !== null && !preg_match('/^[a-zA-Z0-9_-]{1,200}$/D', $sessionId)) throw new RuntimeException('Invalid Typebot session');
        $client = Http::acceptJson()->timeout(15)->withOptions(['connect_timeout' => 5, 'allow_redirects' => false]);
        if (config('whatsapp_typebot.api_token')) $client = $client->withToken(config('whatsapp_typebot.api_token'));
        $url = $sessionId ? '/api/v1/sessions/'.rawurlencode($sessionId).'/continueChat' : '/api/v1/typebots/'.rawurlencode($c['public_id']).'/startChat';
        $body = $sessionId ? ['message' => ['type' => 'text', 'text' => $text]] : ['isStreamEnabled' => false, 'prefilledVariables' => $variables];
        $body['textBubbleContentFormat']='richText';
        $response = $client->post($c['host'].$url, $body);
        if (!$response->successful()) throw new RuntimeException('Typebot HTTP '.$response->status());
        if (strlen($response->body()) > 1048576) throw new RuntimeException('Typebot reply too long');
        $data = $response->json();
        if (!is_array($data) || !is_array($data['messages'] ?? null)) throw new RuntimeException('Invalid Typebot response');
        $data['sessionId'] = $data['sessionId'] ?? $sessionId;
        if (!is_string($data['sessionId']) || !preg_match('/^[a-zA-Z0-9_-]{1,200}$/D', $data['sessionId'])) throw new RuntimeException('Invalid Typebot response');
        return $data;
    }
    private function richText(array $nodes, int $depth = 0): string
    {
        if ($depth > 12) return '';
        $result = '';
        foreach (array_slice($nodes, 0, 100) as $node) {
            if (!is_array($node)) continue;
            if (isset($node['text']) && is_string($node['text'])) $result .= $node['text'];
            if (isset($node['children']) && is_array($node['children'])) $result .= $this->richText($node['children'], $depth + 1);
            if (in_array($node['type'] ?? '', ['p', 'paragraph', 'li'])) $result .= "\n";
            if (strlen($result) > 16000) break;
        }
        return $result;
    }
    public function render(array $data): array
    {
        if (!empty($data['clientSideActions'])) throw new RuntimeException('Use server-side Typebot blocks');
        $texts = [];
        if (count($data['messages']) > 8) throw new RuntimeException('Too many reply bubbles');
        foreach ($data['messages'] as $message) {
            if (($message['type'] ?? '') !== 'text') throw new RuntimeException('Only text bubbles are supported');
            $content = $message['content'] ?? [];
            $text = is_string($content) ? $content : ($content['plainText'] ?? $content['markdown'] ?? $this->richText((array) ($content['richText'] ?? [])));
            $text = trim((string) $text); if ($text !== '') $texts[] = $text;
        }
        $input = $data['input'] ?? null; $choices = []; $choiceValues=[];
        if ($input) {
            $type = $input['type'] ?? '';
            if ($type === 'choice input') {
                if (empty($input['items']) || count($input['items']) > 10 || !empty($input['options']['isMultipleChoice'])) throw new RuntimeException('Unsupported choice input');
                foreach ($input['items'] as $item) {
                    if (!is_string($item['content'] ?? null) || trim($item['content']) === '') throw new RuntimeException('Invalid option');
                    $choices[] = $item['content'];
                    $choiceValues[] = isset($item['value']) && is_string($item['value']) && $item['value'] !== '' ? $item['value'] : $item['content'];
                }
                $menu = []; foreach ($choices as $i => $choice) $menu[] = ($i + 1).'. '.$choice;
                $texts[] = implode("\n", $menu);
            } elseif (in_array($type, ['text input', 'email input', 'number input', 'phone number input', 'url input', 'date input'])) {
                $prompt = $input['options']['labels']['placeholder'] ?? '';
                if (is_string($prompt) && trim($prompt) !== '') $texts[] = strip_tags($prompt);
            } else throw new RuntimeException('Unsupported Typebot input');
        }
        foreach ($texts as $text) if (mb_strlen($text) > 4000) throw new RuntimeException('Typebot reply too long');
        if (count($texts) > 8) throw new RuntimeException('Too many replies');
        if (!$texts && !$input) throw new RuntimeException('Typebot returned no visible reply');
        return ['texts' => $texts, 'choices' => $choices, 'choice_values'=>$choiceValues,
            'awaiting_product_code'=>($input['type'] ?? '') === 'text input' && ($input['options']['variableId'] ?? '') === WhatsAppCatalogService::CODE_VARIABLE,
            'finished' => !$input];
    }
}
