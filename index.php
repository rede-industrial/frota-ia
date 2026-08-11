<?php
/**
 * FROTA DE IAs — Servidor Unificado
 * 
 * Unifica: Runner, Approver, Governanca, Correio, Vigia, Metrics
 * Stack: PHP 8.3 puro (sem framework)
 * Deploy: Render.com
 * 
 * Frota SIGMA Web-V2 — 11/08/2026
 */

// ── Config ──────────────────────────────────────────────────────
$PORT = intval(getenv('PORT') ?: 8080);
$OS_DIR = getenv('FROTA_OS_DIR') ?: '/tmp/frota-os';
$SYNC_TOKEN = getenv('SYNC_TOKEN') ?: '';
$DATA_DIR = __DIR__ . '/data';

if (!is_dir($OS_DIR)) {
    @mkdir($OS_DIR . '/pendentes', 0755, true);
    @mkdir($OS_DIR . '/em_execucao', 0755, true);
    @mkdir($OS_DIR . '/concluidas', 0755, true);
    @mkdir($OS_DIR . '/falhas', 0755, true);
}
if (!is_dir($DATA_DIR)) {
    @mkdir($DATA_DIR, 0755, true);
}

// ── Estado Compartilhado ─────────────────────────────────────────
$estadoPainel = [
    'membros' => [
        ['nome' => 'Margareth', 'papel' => 'Diretora Técnica · Arquitetura', 'status' => 'Livre'],
        ['nome' => 'Pedro', 'papel' => 'Infraestrutura · Git · DevOps', 'status' => 'Livre'],
        ['nome' => 'Carla', 'papel' => 'Backend · Laravel · Python', 'status' => 'Livre'],
        ['nome' => 'Vitória', 'papel' => 'Frontend · UX', 'status' => 'Livre'],
        ['nome' => 'Norma', 'papel' => 'QA · Testes · Requisitos', 'status' => 'Livre'],
        ['nome' => 'Estela', 'papel' => 'PCM · Regras de Negócio', 'status' => 'Livre'],
    ],
    'os' => [],
    'sprint' => 'P0',
    'conclusao' => 0,
    'notificacoes' => [],
    'ultimaAtualizacao' => '',
    'syncCount' => 0,
];

// ── Helpers ──────────────────────────────────────────────────────
function jsonResp($res, $code, $data) {
    header("Content-Type: application/json");
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function lerOs($dir) {
    global $OS_DIR;
    $path = $OS_DIR . '/' . $dir;
    if (!is_dir($path)) return [];
    $files = glob($path . '/*.json');
    $osList = [];
    foreach ($files as $f) {
        $json = json_decode(file_get_contents($f), true);
        if ($json) $osList[] = $json;
    }
    return $osList;
}

function lerTodasOs() {
    $os = [];
    foreach (['pendentes', 'em_execucao', 'concluidas', 'falhas'] as $dir) {
        $os = array_merge($os, lerOs($dir));
    }
    return $os;
}

function atualizarEstadoLocal() {
    global $estadoPainel;
    $todasOs = lerTodasOs();
    $estadoPainel['os'] = $todasOs;
    $concluidas = count(lerOs('concluidas'));
    $total = count($todasOs);
    $estadoPainel['conclusao'] = $total > 0 ? round(($concluidas / $total) * 100, 1) : 0;
    $estadoPainel['ultimaAtualizacao'] = date('d/m/Y H:i:s');
    
    // Atualizar status das IAs
    $emExecucao = lerOs('em_execucao');
    foreach ($estadoPainel['membros'] as &$ia) {
        $ia['status'] = 'Livre';
        unset($ia['osAtual']);
        foreach ($emExecucao as $os) {
            if ($os['responsavel'] === $ia['nome']) {
                $ia['status'] = 'Ocupada';
                $ia['osAtual'] = $os['id'];
                $ia['atividade'] = $os['missao'];
                break;
            }
        }
    }
}

// ── Router ───────────────────────────────────────────────────────
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Health check
if ($uri === '/health' && $method === 'GET') {
    jsonResp(null, 200, ['ok' => true, 'service' => 'frota-ia']);
}

// Estado do painel
if ($uri === '/api/estado' && $method === 'GET') {
    atualizarEstadoLocal();
    jsonResp(null, 200, $estadoPainel);
}

// POST /api/sync — recebe dados do sincronizador local
if ($uri === '/api/sync' && $method === 'POST') {
    $body = file_get_contents('php://input');
    $token = $_SERVER['HTTP_X_SYNC_TOKEN'] ?? '';
    
    if ($SYNC_TOKEN && $token !== $SYNC_TOKEN) {
        jsonResp(null, 403, ['erro' => 'token invalido']);
    }
    
    $dados = json_decode($body, true);
    if (!$dados) {
        jsonResp(null, 400, ['erro' => 'JSON invalido']);
    }
    
    if (!empty($dados['membros'])) $estadoPainel['membros'] = $dados['membros'];
    if (!empty($dados['os'])) $estadoPainel['os'] = $dados['os'];
    if (isset($dados['sprint'])) $estadoPainel['sprint'] = $dados['sprint'];
    if (isset($dados['conclusao'])) $estadoPainel['conclusao'] = $dados['conclusao'];
    if (!empty($dados['notificacoes'])) $estadoPainel['notificacoes'] = $dados['notificacoes'];
    
    $estadoPainel['ultimaAtualizacao'] = date('d/m/Y H:i:s');
    $estadoPainel['syncCount'] = ($estadoPainel['syncCount'] ?? 0) + 1;
    
    jsonResp(null, 200, ['ok' => true, 'syncCount' => $estadoPainel['syncCount']]);
}

// Página principal
if ($uri === '/' || $uri === '/painel') {
    atualizarEstadoLocal();
    ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FROTA DE IAs — Painel Unificado</title>
    <style>
        :root{--bg:#0f1117;--surface:#1a1d27;--border:#2a2d3a;--text:#e4e4e7;--dim:#9ca3af;--accent:#6366f1;--green:#22c55e;--amber:#f59e0b;--red:#ef4444;--cyan:#06b6d4;--purple:#a855f7}
        *{box-sizing:border-box;margin:0;padding:0}
        body{font-family:'Segoe UI',system-ui,sans-serif;background:var(--bg);color:var(--text);padding:24px;max-width:1400px;margin:0 auto}
        h1{font-size:28px;margin-bottom:4px;display:flex;align-items:center;gap:12px}
        .badge{font-size:12px;background:var(--accent);padding:3px 10px;border-radius:20px;font-weight:600}
        .sub{color:var(--dim);font-size:14px;margin-bottom:28px}
        .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-bottom:24px}
        .card{background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:16px}
        .card h3{font-size:14px;color:var(--dim);margin-bottom:4px}
        .card .num{font-size:36px;font-weight:800}
        .tabs{display:flex;gap:8px;margin-bottom:20px}
        .tab{padding:8px 16px;border-radius:8px;cursor:pointer;background:var(--surface);border:1px solid var(--border);color:var(--text);font-size:14px}
        .tab.active{background:var(--accent);border-color:var(--accent)}
        table{width:100%;border-collapse:collapse;background:var(--surface);border-radius:10px;overflow:hidden;border:1px solid var(--border)}
        th{background:#1e2030;padding:12px 16px;text-align:left;font-size:13px;text-transform:uppercase;letter-spacing:0.5px;color:var(--dim);border-bottom:2px solid var(--border)}
        td{padding:12px 16px;font-size:13px;border-bottom:1px solid var(--border)}
        tr:hover td{background:#22253a}
        .status-livre{color:var(--green)}
        .status-ocupada{color:var(--amber)}
        .p0{background:rgba(239,68,68,0.15);color:var(--red);padding:2px 8px;border-radius:6px;font-size:11px}
        .p1{background:rgba(249,115,22,0.15);color:var(--amber);padding:2px 8px;border-radius:6px;font-size:11px}
        .p2{background:rgba(99,102,241,0.15);color:var(--accent);padding:2px 8px;border-radius:6px;font-size:11px}
    </style>
</head>
<body>
<h1>🛰️ FROTA DE IAs <span class="badge">Painel Unificado</span></h1>
<p class="sub">Atualizado às <?= $estadoPainel['ultimaAtualizacao'] ?> · Auto-refresh 30s</p>

<!-- Stats -->
<div class="grid">
    <?php
    $stats = ['Total' => count($estadoPainel['os']), 'Concluídas' => count(lerOs('concluidas')), 'Em Execução' => count(lerOs('em_execucao')), 'Pendentes' => count(lerOs('pendentes')), 'Falhas' => count(lerOs('falhas'))];
    foreach ($stats as $label => $num): ?>
    <div class="card"><h3><?= $label ?></h3><div class="num"><?= $num ?></div></div>
    <?php endforeach; ?>
</div>

<!-- Tabs -->
<div class="tabs">
    <div class="tab active" onclick="showTab('membros')">👥 Membros</div>
    <div class="tab" onclick="showTab('os')">📋 OSs</div>
    <div class="tab" onclick="showTab('notif')">🔔 Notificações</div>
</div>

<!-- Membros -->
<div id="tab-membros">
<table>
    <thead><tr><th>IA</th><th>Papel</th><th>Status</th><th>OS Atual</th><th>Atividade</th></tr></thead>
    <tbody>
    <?php foreach ($estadoPainel['membros'] as $ia): ?>
    <tr>
        <td><strong><?= $ia['nome'] ?></strong></td>
        <td><?= $ia['papel'] ?></td>
        <td class="<?= $ia['status']==='Livre'?'status-livre':'status-ocupada' ?>"><?= $ia['status'] ?></td>
        <td><?= $ia['osAtual'] ?? '—' ?></td>
        <td><?= $ia['atividade'] ?? '—' ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<!-- OSs -->
<div id="tab-os" style="display:none">
<table>
    <thead><tr><th>ID</th><th>Missão</th><th>Responsável</th><th>Prioridade</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($estadoPainel['os'] as $os): ?>
    <tr>
        <td style="font-family:monospace"><?= $os['id'] ?></td>
        <td><?= $os['missao'] ?></td>
        <td><?= $os['responsavel'] ?></td>
        <td><span class="p<?= substr($os['prioridade']??'2',1) ?>"><?= $os['prioridade'] ?></span></td>
        <td><?= $os['status'] ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<!-- Notificações -->
<div id="tab-notif" style="display:none">
<?php if (empty($estadoPainel['notificacoes'])): ?>
    <div class="card" style="text-align:center;padding:40px;color:var(--dim)">Nenhuma notificação pendente</div>
<?php else: ?>
    <?php foreach ($estadoPainel['notificacoes'] as $n): ?>
    <div class="card" style="margin-bottom:8px">
        <strong><?= $n['os_id'] ?></strong> — <?= $n['tipo'] ?><br>
        <span style="color:var(--dim)"><?= $n['mensagem'] ?></span>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
</div>

<script>
function showTab(t){document.querySelectorAll('[id^=tab-]').forEach(e=>e.style.display='none');document.getElementById('tab-'+t).style.display='block';document.querySelectorAll('.tab').forEach(e=>e.classList.remove('active'));event.target.classList.add('active')}
setInterval(()=>location.reload(),30000);
</script>
</body>
</html>
<?php
}

// 404
http_response_code(404);
echo json_encode(['erro' => 'rota nao encontrada']);
