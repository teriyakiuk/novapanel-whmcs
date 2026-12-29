{literal}
<style>
#npw { text-align:left; margin-top:24px; container-type:inline-size; }
#npw .np-card { border:1px solid rgba(128,128,128,.25); border-radius:10px; padding:16px; margin-bottom:14px; }
#npw .np-top { display:flex; flex-wrap:wrap; align-items:center; gap:10px 14px; margin-bottom:12px; }
#npw .np-top .btn { margin-left:auto; }
#npw .np-title { font-weight:600; font-size:1.05em; }
#npw .np-state { font-size:.8em; font-weight:600; padding:2px 10px; border-radius:999px; background:rgba(40,167,69,.15); color:#1e8a3b; }
#npw .np-state.np-off { background:rgba(217,83,79,.15); color:#c9302c; }
#npw .np-facts { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:10px 18px; }
#npw .np-facts small, #npw .np-muted { opacity:.65; font-size:.85em; }
#npw .np-facts small { display:block; }
#npw .np-value { display:flex; align-items:center; gap:6px; min-width:0; }
#npw .np-value span { overflow-wrap:anywhere; }
#npw .np-copy { border:0; background:none; color:inherit; opacity:.55; padding:2px 4px; cursor:pointer; line-height:1; }
#npw .np-copy:hover, #npw .np-copy:focus-visible { opacity:1; }
#npw svg { width:20px; height:20px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
#npw .np-copy svg { width:14px; height:14px; }
#npw .np-links { display:grid; grid-template-columns:repeat(auto-fill,minmax(104px,1fr)); gap:10px; }
#npw .np-links a { display:flex; flex-direction:column; align-items:center; gap:8px; padding:14px 6px; border:1px solid rgba(128,128,128,.22); border-radius:10px; color:inherit; text-decoration:none; font-size:.88em; text-align:center; transition:border-color .15s, background .15s; }
#npw .np-links a:hover, #npw .np-links a:focus-visible { border-color:#3d7bff; background:rgba(61,123,255,.07); }
#npw .np-links svg { color:#3d7bff; width:24px; height:24px; }
#npw .np-use { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:14px; margin-bottom:14px; }
#npw .np-use .np-card { margin:0; }
#npw .np-use strong { font-size:1.25em; }
#npw .np-bar { height:6px; border-radius:3px; background:rgba(128,128,128,.22); overflow:hidden; margin-top:8px; }
#npw .np-bar i { display:block; height:100%; background:#3d7bff; border-radius:3px; }
#npw .np-bar i.np-warn { background:#e08a00; }
#npw .np-bar i.np-full { background:#d9534f; }
#npw .np-graph { position:relative; display:flex; align-items:flex-end; gap:2px; height:130px; margin-top:26px; border-bottom:1px solid rgba(128,128,128,.35); border-top:1px dashed rgba(128,128,128,.22); }
#npw .np-graph > b { position:absolute; top:-20px; left:0; font-weight:400; }
#npw .np-day { position:relative; flex:1 1 0; height:100%; display:flex; align-items:flex-end; justify-content:center; }
#npw .np-day i { width:100%; max-width:18px; background:#3d7bff; border-radius:4px 4px 0 0; }
#npw .np-day:hover { background:rgba(128,128,128,.12); }
#npw .np-day span { display:none; position:absolute; bottom:calc(100% + 4px); left:50%; transform:translateX(-50%); z-index:5; white-space:nowrap; background:#1d2430; color:#fff; border-radius:6px; padding:5px 9px; font-size:12px; pointer-events:none; }
#npw .np-day:hover span { display:block; }
#npw .np-day:nth-child(-n+7) span { left:0; transform:none; }
#npw .np-day:nth-last-child(-n+6) span { left:auto; right:0; transform:none; }
#npw .np-axis { display:flex; justify-content:space-between; margin-top:4px; }
</style>
{/literal}
<div id="npw" data-copied="{$np_lang.copied|escape}">
  <div class="np-card">
    <div class="np-top">
      <span class="np-title">{$np_lang.title|escape}</span>
      {if $np_suspended}<span class="np-state np-off">{$np_lang.suspended|escape}</span>{elseif $np_rows}<span class="np-state">{$np_lang.active|escape}</span>{/if}
      {if !$np_suspended}<a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$np_id}&amp;dosinglesignon=1" target="_blank" rel="noopener">{$np_lang.login|escape}</a>{/if}
    </div>
    <div class="np-facts">
      {foreach ['username' => $np_username, 'email' => $np_email, 'server' => $np_server] as $label => $value}
        {if $value}
          <div>
            <small>{$np_lang.$label|escape}</small>
            <div class="np-value"><span>{$value|escape}</span><button type="button" class="np-copy" hidden data-copy="{$value|escape}" title="{$np_lang.copy|escape}" aria-label="{$np_lang.copy|escape}: {$np_lang.$label|escape}"><svg viewBox="0 0 24 24"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2"/></svg></button></div>
          </div>
        {/if}
      {/foreach}
    </div>
  </div>

  {if $np_shortcuts && !$np_suspended}
    <div class="np-card">
      <div class="np-top"><span class="np-title">{$np_lang.open|escape}</span></div>
      <div class="np-links">
        {foreach $np_shortcuts as $s}
          <a href="clientarea.php?action=productdetails&amp;id={$np_id}&amp;dosinglesignon=1&amp;np_page={$s.page}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true">{$s.icon nofilter}</svg>{$s.label|escape}</a>
        {/foreach}
      </div>
    </div>
  {/if}

  {if $np_rows}
    <div class="np-use">
      {foreach $np_rows as $row}
        <div class="np-card">
          <div class="np-muted">{$row.label|escape}</div>
          <div><strong>{$row.used|escape}</strong> <span class="np-muted">/ {$row.limit|escape}</span></div>
          {if $row.percent !== null}<div class="np-bar"><i class="{if $row.percent >= 90}np-full{elseif $row.percent >= 75}np-warn{/if}" style="width:{$row.percent}%"></i></div>{/if}
        </div>
      {/foreach}
    </div>
  {/if}

  {if $np_traffic}
    <div class="np-card">
      <div class="np-top" style="margin-bottom:0">
        <span class="np-title">{$np_lang.traffic|escape}</span>
        <span class="np-muted" style="margin-left:auto">{$np_lang.month|escape}: {$np_traffic.month}{if $np_traffic.limit} / {$np_traffic.limit}{/if}</span>
      </div>
      {if $np_traffic.percent !== null}<div class="np-bar"><i class="{if $np_traffic.percent >= 90}np-full{elseif $np_traffic.percent >= 75}np-warn{/if}" style="width:{$np_traffic.percent}%"></i></div>{/if}
      {if $np_traffic.empty}
        <p class="np-muted" style="margin:14px 0 0">{$np_lang.empty|escape}</p>
      {else}
        <div class="np-graph" role="img" aria-label="{$np_lang.traffic|escape}">
          {foreach $np_traffic.bars as $bar}<div class="np-day"><i style="height:{$bar.height}%"></i><span>{$bar.date}: {$bar.size}, {$np_lang.requests|escape}: {$bar.requests}</span></div>{/foreach}
          <b class="np-muted">{$np_traffic.max}</b>
        </div>
        <div class="np-axis np-muted"><span>{$np_traffic.first}</span><span>{$np_traffic.last}</span></div>
      {/if}
    </div>
  {/if}
</div>
{literal}
<script>
(function () {
  if (!navigator.clipboard) return;
  document.querySelectorAll('#npw .np-copy').forEach(function (b) {
    b.hidden = false;
    b.addEventListener('click', function () {
      navigator.clipboard.writeText(b.dataset.copy).then(function () {
        b.style.color = '#28a745'; var t = b.title; b.title = document.getElementById('npw').dataset.copied;
        setTimeout(function () { b.style.color = ''; b.title = t; }, 1500);
      });
    });
  });
})();
</script>
{/literal}
