<style>
.vo-stage-wrap {
  position: relative;
  background: linear-gradient(145deg, #F1F5F9 0%, #E2E8F0 55%, #F8FAFC 100%);
  border: 1px solid var(--border-color);
  border-radius: 16px;
  overflow: hidden;
  min-height: 590px;
  box-shadow: var(--shadow-md);
}
[data-bs-theme="dark"] .vo-stage-wrap {
  background: linear-gradient(145deg, #0F172A 0%, #1E293B 100%);
}
#voCanvas {
  width: 100%;
  height: 590px;
  display: block;
  cursor: pointer;
}
.vo-bubbles-layer {
  position: absolute;
  inset: 0;
  pointer-events: none;
  overflow: hidden;
}
.vo-bubble {
  position: absolute;
  transform: translate(-50%, -100%);
  background: rgba(255, 255, 255, 0.94);
  color: #0F172A;
  border: 1px solid rgba(15, 23, 42, 0.1);
  border-radius: 8px;
  padding: 4px 8px;
  box-shadow: 0 4px 12px rgba(15, 23, 42, 0.11);
  font-size: 0.65rem;
  line-height: 1.2;
  max-width: 142px;
  white-space: nowrap;
  pointer-events: auto;
  cursor: pointer;
  transition: transform 0.15s ease, box-shadow 0.15s ease;
  z-index: 5;
}
.vo-bubble-title {
  display: flex;
  align-items: center;
  gap: 3px;
  overflow: hidden;
  text-overflow: ellipsis;
}
.vo-bubble-name {
  overflow: hidden;
  text-overflow: ellipsis;
  font-weight: 700;
}
.vo-bubble-sub {
  overflow: hidden;
  text-overflow: ellipsis;
  font-size: 0.61rem;
  color: #64748B;
  margin-top: 1px;
}
.vo-bubble.compact {
  padding: 2px 6px;
  max-width: 118px;
  background: rgba(255, 255, 255, 0.88);
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
}
.vo-bubble.compact .vo-bubble-sub,
.vo-bubble.compact .vo-prog-wrap {
  display: none;
}
.vo-bubble.compact:hover {
  max-width: 165px;
  padding: 4px 8px;
  background: rgba(255, 255, 255, 0.98);
  z-index: 30 !important;
}
.vo-bubble.compact:hover .vo-bubble-sub {
  display: block;
}
.vo-bubble.compact:hover .vo-prog-wrap {
  display: flex;
}
.vo-bubble:hover, .vo-bubble.selected {
  box-shadow: 0 8px 18px rgba(215, 25, 32, 0.22);
  border-color: #D71920;
  z-index: 25;
}
.vo-bubble::after {
  content: '';
  position: absolute;
  left: 50%;
  bottom: -3.5px;
  transform: translateX(-50%) rotate(45deg);
  width: 6px;
  height: 6px;
  background: #fff;
  border-right: 1px solid rgba(15, 23, 42, 0.08);
  border-bottom: 1px solid rgba(15, 23, 42, 0.08);
}
.vo-dot {
  display: inline-block;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  margin-right: 3px;
  flex-shrink: 0;
  vertical-align: middle;
}
.vo-dot.online { background: #10B981; box-shadow: 0 0 0 2px rgba(16,185,129,0.2); }
.vo-dot.working { background: #2563EB; box-shadow: 0 0 0 2px rgba(37,99,235,0.25); }
.vo-dot.away { background: #94A3B8; }
.vo-prog-wrap {
  display: flex;
  align-items: center;
  gap: 5px;
  margin-top: 3px;
}
.vo-prog-track {
  flex: 1;
  min-width: 48px;
  height: 3.5px;
  background: #E2E8F0;
  border-radius: 99px;
  overflow: hidden;
}
.vo-prog-fill {
  height: 100%;
  border-radius: 99px;
  transition: width 0.35s ease;
}
.vo-prog-pct {
  font-size: 0.58rem;
  font-weight: 700;
  color: #475569;
}
.vo-hud {
  position: absolute;
  top: 14px;
  left: 14px;
  z-index: 20;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.vo-hud-pill {
  background: rgba(255, 255, 255, 0.92);
  color: #0F172A;
  backdrop-filter: blur(8px);
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 999px;
  padding: 5px 12px;
  font-size: 0.76rem;
  font-weight: 600;
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
}
.vo-controls {
  position: absolute;
  bottom: 14px;
  left: 14px;
  z-index: 20;
  display: flex;
  gap: 6px;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <h4 class="fw-bold mb-1">Virtual Office 2.5D — <?= e($appSettings['unit_name'] ?? 'Live Floor') ?></h4>
    <p class="text-muted small mb-0">Visualisasi lantai kantor digital real-time: Pimpinan, Staf, dan AI Staff — <?= e($appSettings['organization_name'] ?? '') ?></p>
  </div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <?php if (!empty($departments) && count($departments) > 1): ?>
      <form method="GET" action="<?= e(url('/virtual-office')) ?>">
        <select name="department_id" class="form-select form-select-sm" onchange="this.form.submit()">
          <option value="0">Semua Unit Kerja</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= (int) $d['id'] ?>" <?= (int) ($selectedDeptId ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    <?php endif; ?>
    <button type="button" class="btn btn-ai btn-sm" id="btnSimulateOrch">
      <i class="fa-solid fa-diagram-project me-1"></i>Simulasi Kolaborasi AI
    </button>
    <button type="button" class="btn btn-outline-danger btn-sm" id="btnRefreshVo">
      <i class="fa-solid fa-rotate me-1"></i>Refresh Live
    </button>
  </div>
</div>

<div class="row g-3">
  <!-- 2.5D Isometric Office Floor -->
  <div class="col-xl-9">
    <div class="vo-stage-wrap" id="voStageWrap">
      <div class="vo-hud">
        <div class="vo-hud-pill"><span class="vo-dot online"></span><span id="hudAgents"><?= (int) $initialState['hud']['online_agents'] ?></span> AI Staff Online</div>
        <div class="vo-hud-pill"><i class="fa-solid fa-list-check text-danger me-1"></i><span id="hudTasks"><?= (int) $initialState['hud']['active_tasks'] ?></span> Tugas Aktif</div>
        <div class="vo-hud-pill"><i class="fa-solid fa-newspaper text-primary me-1"></i><span id="hudNews"><?= (int) $initialState['hud']['pending_news'] ?></span> Berita Review</div>
        <div class="vo-hud-pill"><i class="fa-regular fa-clock text-secondary me-1"></i><span id="hudTime"><?= e($initialState['server_time']) ?></span></div>
      </div>

      <canvas id="voCanvas"></canvas>
      <div class="vo-bubbles-layer" id="voBubbles"></div>

      <div class="vo-controls">
        <button type="button" class="btn btn-light border btn-sm shadow-sm" id="btnToggleBubbles" title="Tampilkan/Sembunyikan Detail Semua Balon Status">
          <i class="fa-regular fa-comment-dots me-1"></i>Detail Semua
        </button>
        <button type="button" class="btn btn-light border btn-sm shadow-sm" id="btnResetPositions" title="Kembalikan Semua ke Meja">
          <i class="fa-solid fa-arrows-to-dot me-1"></i>Kembali ke Meja
        </button>
        <button type="button" class="btn btn-success btn-sm shadow-sm" id="btnToggleAutoActivity" title="Aktifkan/Nonaktifkan Aktivitas Otomatis Kantor">
          <i class="fa-solid fa-bolt me-1"></i>Auto Aktivitas: ON
        </button>
      </div>
    </div>
  </div>

  <!-- Inspector & Live Status Sidebar -->
  <div class="col-xl-3 d-flex flex-column gap-3">
    <!-- Selected Entity Card -->
    <div class="card-enterprise p-3" id="voInspector">
      <div class="d-flex align-items-center gap-2 mb-2">
        <div class="kpi-icon text-white" id="inspIcon" style="width:40px;height:40px;background:#D71920;font-size:1rem;">
          <i class="fa-solid fa-building-user"></i>
        </div>
        <div class="overflow-hidden">
          <div class="fw-bold small text-truncate" id="inspName">Klik Avatar di Peta</div>
          <div class="text-muted text-truncate" style="font-size:0.74rem;" id="inspRole">Pilih staf atau AI Staff</div>
        </div>
      </div>
      <div class="p-2 rounded bg-body-tertiary border small mb-2" id="inspBubble">
        Klik meja atau balon status pada lantai kantor untuk melihat aktivitas, progres pekerjaan, membuka chat AI, atau memanggil ke ruang rapat/arahan.
      </div>
      <div class="mb-2" id="inspProgressWrap">
        <div class="d-flex justify-content-between align-items-center small mb-1">
          <span class="fw-semibold text-muted" style="font-size:0.74rem;">Progres Pekerjaan</span>
          <span class="badge bg-primary" id="inspProgressPct">0%</span>
        </div>
        <div class="progress" style="height:7px;">
          <div class="progress-bar bg-primary" id="inspProgressBar" style="width:0%"></div>
        </div>
        <div class="text-muted mt-1" style="font-size:0.72rem;" id="inspProgressLabel">-</div>
      </div>
      <div class="mb-2" id="inspWorkItems"></div>
      <div class="small text-muted mb-3" id="inspMeta">Status: Live Isometric Mode</div>
      <div class="d-grid gap-2" id="inspActions"></div>
    </div>

    <!-- Update My Live Status -->
    <div class="card-enterprise p-3">
      <h6 class="fw-bold small mb-2"><i class="fa-solid fa-user-pen text-danger me-1"></i>Status Live Saya di Kantor</h6>
      <form id="myStatusForm">
        <div class="mb-2">
          <select id="myRoomSelect" class="form-select form-select-sm">
            <option value="executive">Ruang Kepala Bagian</option>
            <option value="desk">Meja Kerja Utama</option>
            <option value="meeting">Ruang Rapat &amp; Briefing</option>
            <option value="lounge">Area Lounge PMI</option>
          </select>
        </div>
        <div class="mb-2">
          <input type="text" id="myStatusInput" class="form-control form-control-sm" placeholder="cth: Menyampaikan arahan / Review berita..." maxlength="80" required>
        </div>
        <button type="submit" class="btn btn-pmi btn-sm w-100">Perbarui Status &amp; Lokasi</button>
      </form>
    </div>

    <!-- Quick Directory -->
    <div class="card-enterprise p-3 flex-grow-1 overflow-auto" style="max-height:220px;">
      <h6 class="fw-bold small mb-2">Penghuni Kantor Aktif</h6>
      <div class="list-group list-group-flush" id="voEntityList"></div>
    </div>
  </div>
</div>

<script>
(function () {
  'use strict';

  const initialData = <?= json_encode($initialState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  const currentUserId = <?= (int) ($currentUser['id'] ?? 0) ?>;

  const canvas = document.getElementById('voCanvas');
  const ctx = canvas.getContext('2d');
  const bubblesLayer = document.getElementById('voBubbles');

  // Isometric Grid Projection (cols: 0..14, rows: 0..12)
  const COLS = 14;
  const ROWS = 12;
  let tileW = 54;
  let tileH = 27;
  let originX = 450;
  let originY = 95;

  function resizeCanvas() {
    const rect = canvas.parentElement.getBoundingClientRect();
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas.width = rect.width * dpr;
    canvas.height = 590 * dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    const scale = Math.min(rect.width / 860, 1.12);
    tileW = Math.max(36, 54 * scale);
    tileH = tileW * 0.5;
    originX = rect.width * 0.50;
    originY = Math.max(70, 92 * scale);
  }

  function iso(gx, gy, gz = 0) {
    return {
      x: originX + (gx - gy) * (tileW / 2),
      y: originY + (gx + gy) * (tileH / 2) - gz
    };
  }

  // Room & Desk Coordinates
  const ROOM_POINTS = {
    executive: { gx: 10.6, gy: 2.3, label: 'Ruang Kepala Bagian' },
    executive_visitor: { gx: 9.2, gy: 3.3, label: 'Ruang Kepala Bagian' },
    meeting: { gx: 11.4, gy: 7.4, label: 'Ruang Rapat' },
    lounge: { gx: 6.8, gy: 9.8, label: 'Lounge PMI' },
    corridor: { gx: 7.4, gy: 4.5 }
  };

  // 7 AI Staff Desk slots (2 tidy rows like the reference image)
  const AI_DESKS = [
    { gx: 4.2, gy: 1.8 }, // AI Secretary
    { gx: 2.2, gy: 3.4 }, // AI Journalist
    { gx: 4.8, gy: 3.8 }, // AI Social Media
    { gx: 1.8, gy: 5.5 }, // AI Creative Designer
    { gx: 4.4, gy: 5.9 }, // AI Media Analyst
    { gx: 2.8, gy: 7.5 }, // AI Information Officer
    { gx: 5.4, gy: 7.7 }  // AI IT Assistant
  ];

  // Human staff seats (Head goes to executive room, others to meeting/desks)
  const HUMAN_SEATS = [
    { gx: 10.7, gy: 2.2 }, // Executive desk
    { gx: 6.4, gy: 1.8 },
    { gx: 10.6, gy: 6.6 },
    { gx: 11.8, gy: 6.6 },
    { gx: 10.6, gy: 8.2 },
    { gx: 11.8, gy: 8.2 }
  ];

  const SHIRT_PALETTE = ['#2563EB', '#D71920', '#7C3AED', '#EA580C', '#0891B2', '#DC2626', '#059669', '#0F172A', '#DB2777'];

  let entities = [];
  let selectedId = null;
  let showAllBubbles = false;
  let autoActivityEnabled = true;
  let animTick = 0;
  const particles = [];
  const dataPackets = [
    { path: [{ gx: 4.2, gy: 1.8 }, { gx: 7.4, gy: 2.2 }, { gx: 10.7, gy: 2.2 }], t: 0.0, speed: 0.0045, color: '#38BDF8' },
    { path: [{ gx: 2.2, gy: 3.4 }, { gx: 7.4, gy: 4.5 }, { gx: 11.4, gy: 7.4 }], t: 0.35, speed: 0.0038, color: '#EF4444' },
    { path: [{ gx: 4.8, gy: 3.8 }, { gx: 7.4, gy: 4.5 }, { gx: 10.7, gy: 2.2 }], t: 0.65, speed: 0.0042, color: '#10B981' },
    { path: [{ gx: 5.4, gy: 7.7 }, { gx: 7.4, gy: 6.0 }, { gx: 11.4, gy: 7.4 }], t: 0.15, speed: 0.0040, color: '#F59E0B' },
    { path: [{ gx: 4.4, gy: 5.9 }, { gx: 7.4, gy: 4.5 }, { gx: 10.7, gy: 2.2 }], t: 0.80, speed: 0.0035, color: '#8B5CF6' }
  ];

  function buildEntities(state) {
    const prevMap = {};
    entities.forEach(e => { prevMap[e.id] = e; });
    const next = [];

    // 1. AI Agents
    (state.ai_agents || []).forEach((ag, i) => {
      const home = AI_DESKS[i % AI_DESKS.length];
      const prev = prevMap[ag.id];
      const keepMotion = prev && (prev.autoBusy || (prev.waypoints && prev.waypoints.length > 0));
      next.push({
        ...ag,
        originalBubble: ag.bubble,
        bubble: keepMotion ? prev.bubble : ag.bubble,
        homeX: home.gx,
        homeY: home.gy,
        gx: prev ? prev.gx : home.gx,
        gy: prev ? prev.gy : home.gy,
        targetX: prev ? prev.targetX : home.gx,
        targetY: prev ? prev.targetY : home.gy,
        waypoints: prev ? prev.waypoints : [],
        carrying: keepMotion ? (prev.carrying || '') : '',
        autoBusy: keepMotion ? !!prev.autoBusy : false,
        shirt: ag.color || SHIRT_PALETTE[i % SHIRT_PALETTE.length],
        hair: i % 2 === 0 ? '#1E293B' : '#451A03'
      });
    });

    // 2. Human Staff
    let humanSeatIdx = 1;
    let headPlaced = false;
    (state.staff || []).forEach((st, i) => {
      let home;
      if (st.room === 'executive' || (st.is_head && !headPlaced)) {
        home = HUMAN_SEATS[0];
        headPlaced = true;
      } else if (st.room === 'meeting') {
        home = { gx: 11.2, gy: 7.4 };
      } else if (st.room === 'lounge') {
        home = { gx: 6.8, gy: 9.7 };
      } else {
        home = HUMAN_SEATS[humanSeatIdx % HUMAN_SEATS.length];
        humanSeatIdx++;
      }
      const prev = prevMap[st.id];
      const keepMotion = prev && (prev.autoBusy || (prev.waypoints && prev.waypoints.length > 0));
      next.push({
        ...st,
        originalBubble: st.bubble,
        bubble: keepMotion ? prev.bubble : st.bubble,
        homeX: home.gx,
        homeY: home.gy,
        gx: prev ? prev.gx : home.gx,
        gy: prev ? prev.gy : home.gy,
        targetX: home.gx,
        targetY: home.gy,
        waypoints: prev ? prev.waypoints : [],
        carrying: keepMotion ? (prev.carrying || '') : '',
        autoBusy: keepMotion ? !!prev.autoBusy : false,
        shirt: st.is_head ? '#1E3A8A' : '#D71920',
        hair: '#0F172A'
      });
    });

    entities = next;
    renderEntityList();
    rebuildBubbles();
    if (!selectedId && entities.length) {
      selectEntity(entities[0].id);
    }
  }

  function sendEntityTo(id, destKey, customBubble, silent = false, carrying = '') {
    const ent = entities.find(e => e.id === id);
    if (!ent) return;
    let dest;
    if (destKey === 'home') {
      dest = { gx: ent.homeX, gy: ent.homeY };
    } else if (destKey === 'executive') {
      dest = ent.is_head ? ROOM_POINTS.executive : ROOM_POINTS.executive_visitor;
    } else {
      dest = ROOM_POINTS[destKey] || { gx: ent.homeX, gy: ent.homeY };
    }
    ent.waypoints = [
      { gx: ROOM_POINTS.corridor.gx, gy: ROOM_POINTS.corridor.gy },
      { gx: dest.gx + (Math.random() * 0.35 - 0.175), gy: dest.gy + (Math.random() * 0.35 - 0.175) }
    ];
    if (customBubble !== undefined && customBubble !== null) {
      ent.bubble = customBubble;
    }
    ent.carrying = carrying;
    if (!silent) {
      selectEntity(ent.id);
    }
    rebuildBubbles();
  }

  // Drawing Helpers
  function drawPoly(pts, fill, stroke, lineWidth = 1) {
    ctx.beginPath();
    ctx.moveTo(pts[0].x, pts[0].y);
    for (let i = 1; i < pts.length; i++) ctx.lineTo(pts[i].x, pts[i].y);
    ctx.closePath();
    if (fill) { ctx.fillStyle = fill; ctx.fill(); }
    if (stroke) { ctx.strokeStyle = stroke; ctx.lineWidth = lineWidth; ctx.stroke(); }
  }

  function drawIsoBox(gx, gy, w, d, h, topColor, leftColor, rightColor) {
    const p0 = iso(gx, gy, 0);
    const p1 = iso(gx + w, gy, 0);
    const p2 = iso(gx + w, gy + d, 0);
    const p3 = iso(gx, gy + d, 0);

    const t0 = iso(gx, gy, h);
    const t1 = iso(gx + w, gy, h);
    const t2 = iso(gx + w, gy + d, h);
    const t3 = iso(gx, gy + d, h);

    // Left face (gy + d)
    drawPoly([p3, p2, t2, t3], leftColor, 'rgba(15,23,42,0.12)', 0.8);
    // Right face (gx + w)
    drawPoly([p1, p2, t2, t1], rightColor, 'rgba(15,23,42,0.12)', 0.8);
    // Top face
    drawPoly([t0, t1, t2, t3], topColor, 'rgba(15,23,42,0.12)', 0.8);
  }

  function drawFloor() {
    // Base drop shadow
    const f0 = iso(0, 0, -8), f1 = iso(COLS, 0, -8), f2 = iso(COLS, ROWS, -8), f3 = iso(0, ROWS, -8);
    drawPoly([f0, f1, f2, f3], 'rgba(15, 23, 42, 0.14)', null);

    // Slab thickness
    drawIsoBox(0, 0, COLS, ROWS, 8, '#F6E5C8', '#D9BC91', '#C8A87A');

    // Wooden planks grid
    ctx.strokeStyle = 'rgba(161, 120, 72, 0.16)';
    ctx.lineWidth = 1;
    for (let x = 0; x <= COLS; x++) {
      const a = iso(x, 0, 8), b = iso(x, ROWS, 8);
      ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke();
    }
    for (let y = 0; y <= ROWS; y++) {
      const a = iso(0, y, 8), b = iso(COLS, y, 8);
      ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke();
    }

    // Subtle zone floor tints
    // Executive Room Carpet (8..13.8, 0.2..4.8)
    drawPoly([iso(8.1, 0.2, 8.5), iso(13.8, 0.2, 8.5), iso(13.8, 4.8, 8.5), iso(8.1, 4.8, 8.5)], 'rgba(241, 245, 249, 0.72)', 'rgba(148,163,184,0.3)');
    // Meeting Room Carpet (8.8..13.8, 5.2..10.8)
    drawPoly([iso(8.8, 5.2, 8.5), iso(13.8, 5.2, 8.5), iso(13.8, 10.8, 8.5), iso(8.8, 10.8, 8.5)], 'rgba(226, 232, 240, 0.45)', 'rgba(148,163,184,0.25)');

    // Back Left Wall (x=0, y=0..ROWS)
    drawPoly([iso(0, 0, 8), iso(0, ROWS, 8), iso(0, ROWS, 64), iso(0, 0, 64)], '#F8FAFC', '#CBD5E1', 1);
    // Back Right Wall (y=0, x=0..COLS)
    drawPoly([iso(0, 0, 8), iso(COLS, 0, 8), iso(COLS, 0, 64), iso(0, 0, 64)], '#FFFFFF', '#CBD5E1', 1);

    // Brand Primary Accent Stripe on Back Wall
    drawPoly([iso(0.4, 0, 44), iso(6.2, 0, 44), iso(6.2, 0, 56), iso(0.4, 0, 56)], <?= json_encode($appSettings['primary_color'] ?? '#D71920') ?>, null);

    // Command Center Wall Display on Back Right Wall
    drawWallDisplay();

    // Dynamic Zone Labels on Floor
    ctx.save();
    ctx.font = '700 10px "Plus Jakarta Sans", sans-serif';
    ctx.fillStyle = 'rgba(15, 23, 42, 0.45)';
    const lblExec = iso(10.8, 0.8, 9);
    ctx.fillText(<?= json_encode($appSettings['vo_room_exec'] ?? 'RUANG PIMPINAN') ?>, lblExec.x - 46, lblExec.y);
    const lblMeet = iso(11.3, 5.7, 9);
    ctx.fillText(<?= json_encode($appSettings['vo_room_meeting'] ?? 'RUANG RAPAT') ?>, lblMeet.x - 32, lblMeet.y);
    const lblAi = iso(2.5, 0.7, 9);
    ctx.fillText(<?= json_encode($appSettings['vo_room_work'] ?? 'AREA AI STAFF') ?>, lblAi.x - 30, lblAi.y);
    ctx.restore();
  }

  function drawWallDisplay() {
    const b0 = iso(1.2, 0.05, 16), b1 = iso(5.4, 0.05, 16), b2 = iso(5.4, 0.05, 40), b3 = iso(1.2, 0.05, 40);
    drawPoly([b0, b1, b2, b3], '#0F172A', '#334155', 1.5);
    // PMI Cross Badge
    const pm = iso(1.75, 0.08, 33);
    ctx.fillStyle = '#D71920';
    ctx.fillRect(pm.x - 3, pm.y - 7, 6, 14);
    ctx.fillRect(pm.x - 7, pm.y - 3, 14, 6);
    // Blinking LIVE indicator
    if (Math.floor(animTick / 25) % 2 === 0) {
      const ld = iso(4.9, 0.08, 35);
      ctx.fillStyle = '#10B981';
      ctx.beginPath(); ctx.arc(ld.x, ld.y, 3, 0, Math.PI * 2); ctx.fill();
    }
    // Animated bar charts
    const barColors = ['#38BDF8', '#10B981', '#F59E0B', '#EF4444', '#A78BFA'];
    for (let i = 0; i < 5; i++) {
      const gx = 2.4 + i * 0.52;
      const h = 5 + Math.abs(Math.sin(animTick * 0.045 + i * 1.1)) * 13;
      const p0 = iso(gx, 0.08, 19), p1 = iso(gx + 0.34, 0.08, 19), p2 = iso(gx + 0.34, 0.08, 19 + h), p3 = iso(gx, 0.08, 19 + h);
      drawPoly([p0, p1, p2, p3], barColors[i % barColors.length], null);
    }
  }

  function drawDataStreams() {
    dataPackets.forEach(pkt => {
      pkt.t = (pkt.t + pkt.speed) % 1;
      // Draw faint floor conduit
      ctx.save();
      ctx.strokeStyle = 'rgba(59, 130, 246, 0.14)';
      ctx.setLineDash([4, 5]);
      ctx.lineWidth = 1.2;
      ctx.beginPath();
      pkt.path.forEach((pt, idx) => {
        const sp = iso(pt.gx, pt.gy, 8.6);
        if (idx === 0) ctx.moveTo(sp.x, sp.y);
        else ctx.lineTo(sp.x, sp.y);
      });
      ctx.stroke();
      ctx.restore();

      // Interpolate packet position along 2 segments
      const segs = pkt.path.length - 1;
      const scaled = pkt.t * segs;
      const si = Math.min(segs - 1, Math.floor(scaled));
      const lt = scaled - si;
      const a = pkt.path[si], b = pkt.path[si + 1];
      const gx = a.gx + (b.gx - a.gx) * lt;
      const gy = a.gy + (b.gy - a.gy) * lt;
      const p = iso(gx, gy, 9.5);
      ctx.save();
      ctx.fillStyle = pkt.color;
      ctx.shadowColor = pkt.color;
      ctx.shadowBlur = 8;
      ctx.beginPath(); ctx.arc(p.x, p.y, 2.8, 0, Math.PI * 2); ctx.fill();
      ctx.restore();
    });
  }

  function drawGlassPartition(x1, y1, x2, y2, height = 46) {
    const b1 = iso(x1, y1, 8), b2 = iso(x2, y2, 8);
    const t1 = iso(x1, y1, 8 + height), t2 = iso(x2, y2, 8 + height);
    drawPoly([b1, b2, t2, t1], 'rgba(226, 232, 240, 0.36)', '#1E293B', 1.8);
  }

  function drawDesk(gx, gy, isExec = false, idx = 0) {
    const w = isExec ? 1.8 : 1.45;
    const d = isExec ? 1.0 : 0.85;
    // Desk top
    drawIsoBox(gx - w/2, gy - d/2, w, d, 22, '#E8C38E', '#C99E64', '#B58950');
    // Monitor
    drawIsoBox(gx - 0.35, gy - 0.25, 0.7, 0.14, 34, '#334155', '#0F172A', '#1E293B');
    // Screen glow
    const s0 = iso(gx - 0.3, gy - 0.1, 24), s1 = iso(gx + 0.3, gy - 0.1, 24), s2 = iso(gx + 0.3, gy - 0.1, 33), s3 = iso(gx - 0.3, gy - 0.1, 33);
    drawPoly([s0, s1, s2, s3], isExec ? '#7F1D1D' : '#1E3A8A', null);
    // Animated screen activity bars
    const pulse = (Math.sin(animTick * 0.12 + idx * 1.3) + 1) * 0.5;
    const barW = 0.15 + pulse * 0.35;
    const b0 = iso(gx - 0.24, gy - 0.09, 27), b1 = iso(gx - 0.24 + barW, gy - 0.09, 27), b2 = iso(gx - 0.24 + barW, gy - 0.09, 30), b3 = iso(gx - 0.24, gy - 0.09, 30);
    drawPoly([b0, b1, b2, b3], isExec ? '#F87171' : '#38BDF8', null);
    // Status LED
    const led = iso(gx + 0.22, gy - 0.09, 25.5);
    ctx.fillStyle = Math.floor((animTick + idx * 9) / 20) % 2 === 0 ? '#10B981' : '#34D399';
    ctx.beginPath(); ctx.arc(led.x, led.y, 1.8, 0, Math.PI * 2); ctx.fill();
  }

  function drawPlant(gx, gy) {
    drawIsoBox(gx - 0.22, gy - 0.22, 0.44, 0.44, 15, '#B45309', '#92400E', '#78350F');
    const sway = Math.sin(animTick * 0.04 + gx) * 1.5;
    const c = iso(gx, gy, 24);
    ctx.fillStyle = '#15803D';
    ctx.beginPath(); ctx.arc(c.x + sway * 0.5, c.y, 11, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#22C55E';
    ctx.beginPath(); ctx.arc(c.x - 4 + sway, c.y - 4, 7, 0, Math.PI * 2); ctx.fill();
  }

  function drawLounge() {
    // Olive green sofa (like reference image)
    drawIsoBox(5.6, 10.2, 2.2, 0.85, 16, '#849B64', '#677C4B', '#54663C');
    drawIsoBox(5.6, 10.85, 2.2, 0.25, 28, '#778E59', '#5A6D41', '#4A5B34');
    // Coffee table
    drawIsoBox(6.1, 9.0, 1.1, 0.7, 12, '#E8C38E', '#C99E64', '#B58950');
    // Coffee cup & gentle rising steam
    const cup = iso(6.65, 9.35, 15);
    ctx.fillStyle = '#FFFFFF';
    ctx.beginPath(); ctx.arc(cup.x, cup.y, 3.2, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = '#78350F';
    ctx.beginPath(); ctx.arc(cup.x, cup.y, 1.8, 0, Math.PI * 2); ctx.fill();
    for (let s = 0; s < 2; s++) {
      const phase = ((animTick * 0.03 + s * 0.5) % 1);
      ctx.fillStyle = `rgba(148, 163, 184, ${(1 - phase) * 0.45})`;
      ctx.beginPath();
      ctx.arc(cup.x + Math.sin(phase * 6 + s) * 2.5, cup.y - 4 - phase * 12, 1.6, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  function drawMeetingTable() {
    drawIsoBox(10.4, 6.7, 2.2, 1.5, 21, '#E8C38E', '#C99E64', '#B58950');
  }

  function drawAvatar(ent) {
    const isWalking = ent.waypoints.length > 0;
    const walkStride = isWalking ? Math.sin(animTick * 0.32) : 0;
    const bob = isWalking ? Math.abs(Math.sin(animTick * 0.32)) * 4.5 : Math.sin(animTick * 0.06 + ent.gx) * 1.1;
    const base = iso(ent.gx, ent.gy, 8);
    const isSel = ent.id === selectedId;

    // Selection or Active Ring
    if (isSel || ent.status === 'working' || isWalking) {
      ctx.save();
      ctx.strokeStyle = isSel ? '#D71920' : (ent.type === 'ai' ? '#2563EB' : '#10B981');
      ctx.lineWidth = isSel ? 2.8 : 2;
      ctx.beginPath();
      ctx.ellipse(base.x, base.y + 2, 18 + Math.sin(animTick * 0.1) * 2, 9 + Math.sin(animTick * 0.1), 0, 0, Math.PI * 2);
      ctx.stroke();
      ctx.restore();
    }

    // Shadow
    ctx.fillStyle = 'rgba(15, 23, 42, 0.22)';
    ctx.beginPath();
    ctx.ellipse(base.x, base.y + 2, 11, 5.5, 0, 0, Math.PI * 2);
    ctx.fill();

    // Animated Legs
    const bodyY = base.y - 12 - bob;
    ctx.strokeStyle = '#1E293B';
    ctx.lineWidth = 3.2;
    ctx.lineCap = 'round';
    ctx.beginPath();
    ctx.moveTo(base.x - 3, bodyY + 9);
    ctx.lineTo(base.x - 3 - walkStride * 4, base.y + 1);
    ctx.moveTo(base.x + 3, bodyY + 9);
    ctx.lineTo(base.x + 3 + walkStride * 4, base.y + 1);
    ctx.stroke();

    // Body / Torso
    ctx.fillStyle = ent.shirt || '#2563EB';
    ctx.beginPath();
    ctx.roundRect(base.x - 8, bodyY - 6, 16, 16, 6);
    ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,0.6)';
    ctx.lineWidth = 1;
    ctx.stroke();

    // Animated Arms (swinging when walking, typing motion at desk)
    const armOffset = isWalking ? walkStride * 4.5 : Math.sin(animTick * 0.35 + ent.gx) * 1.8;
    ctx.strokeStyle = ent.shirt || '#2563EB';
    ctx.lineWidth = 3;
    ctx.beginPath();
    ctx.moveTo(base.x - 8, bodyY - 2);
    ctx.lineTo(base.x - 11, bodyY + 4 + armOffset);
    ctx.moveTo(base.x + 8, bodyY - 2);
    ctx.lineTo(base.x + 11, bodyY + 4 - armOffset);
    ctx.stroke();

    // Head
    const headY = bodyY - 12;
    ctx.fillStyle = '#FCD5B5';
    ctx.beginPath();
    ctx.arc(base.x, headY, 8.5, 0, Math.PI * 2);
    ctx.fill();

    // Hair / Cap
    ctx.fillStyle = ent.hair || '#1E293B';
    ctx.beginPath();
    ctx.arc(base.x, headY - 2.5, 8.5, Math.PI, Math.PI * 2);
    ctx.fill();

    // AI Badge Antenna Dot + Orbit Sparkle for AI Staff
    if (ent.type === 'ai') {
      ctx.fillStyle = '#38BDF8';
      ctx.beginPath();
      ctx.arc(base.x + 8, headY - 7, 3.2, 0, Math.PI * 2);
      ctx.fill();
      if (ent.status === 'working' || !isWalking) {
        const sx = base.x + 8 + Math.cos(animTick * 0.14) * 5.5;
        const sy = headY - 7 + Math.sin(animTick * 0.14) * 3.5;
        ctx.fillStyle = 'rgba(56, 189, 248, 0.85)';
        ctx.beginPath(); ctx.arc(sx, sy, 1.5, 0, Math.PI * 2); ctx.fill();
      }
    }

    // Carrying item badge (doc / coffee)
    if (ent.carrying === 'doc') {
      ctx.fillStyle = '#FFFFFF';
      ctx.strokeStyle = '#D71920';
      ctx.lineWidth = 1.2;
      ctx.fillRect(base.x + 9, bodyY - 3, 7, 9);
      ctx.strokeRect(base.x + 9, bodyY - 3, 7, 9);
    } else if (ent.carrying === 'coffee') {
      ctx.fillStyle = '#92400E';
      ctx.beginPath(); ctx.arc(base.x + 11, bodyY + 1, 3.2, 0, Math.PI * 2); ctx.fill();
    }
  }

  function updateMovement() {
    const speed = 0.055;
    entities.forEach(ent => {
      if (!ent.waypoints || ent.waypoints.length === 0) return;
      const wp = ent.waypoints[0];
      const dx = wp.gx - ent.gx;
      const dy = wp.gy - ent.gy;
      const dist = Math.hypot(dx, dy);
      if (dist <= speed) {
        ent.gx = wp.gx;
        ent.gy = wp.gy;
        ent.waypoints.shift();
      } else {
        ent.gx += (dx / dist) * speed;
        ent.gy += (dy / dist) * speed;
        if (animTick % 6 === 0) {
          particles.push({ gx: ent.gx, gy: ent.gy, life: 1.0 });
        }
      }
    });
  }

  function drawParticles() {
    for (let i = particles.length - 1; i >= 0; i--) {
      const pt = particles[i];
      pt.life -= 0.04;
      if (pt.life <= 0) {
        particles.splice(i, 1);
        continue;
      }
      const p = iso(pt.gx, pt.gy, 8.5);
      ctx.fillStyle = `rgba(148, 163, 184, ${pt.life * 0.45})`;
      ctx.beginPath();
      ctx.arc(p.x, p.y, 2.5 * pt.life, 0, Math.PI * 2);
      ctx.fill();
    }
  }

  function progressColor(pct, type) {
    if (pct >= 100) return '#10B981';
    if (pct >= 60) return type === 'ai' ? '#2563EB' : '#0EA5E9';
    if (pct >= 25) return '#F59E0B';
    return '#94A3B8';
  }

  function rebuildBubbles() {
    bubblesLayer.innerHTML = '';
    entities.forEach(ent => {
      const pct = Math.max(0, Math.min(100, Number(ent.progress || 0)));
      const barColor = progressColor(pct, ent.type);
      const isWalking = ent.waypoints && ent.waypoints.length > 0;
      const isFull = showAllBubbles || ent.id === selectedId || isWalking;
      const div = document.createElement('div');
      div.className = 'vo-bubble' + (ent.id === selectedId ? ' selected' : '') + (isFull ? '' : ' compact');
      div.dataset.id = ent.id;
      div.innerHTML = `
        <div class="vo-bubble-title">
          <span class="vo-dot ${ent.status}"></span>
          <span class="vo-bubble-name">${escapeHtml(ent.name)}</span>
          ${isFull ? '' : `<span class="ms-1 text-muted fw-semibold" style="font-size:0.58rem;">${pct}%</span>`}
        </div>
        <div class="vo-bubble-sub">${escapeHtml(ent.bubble)}</div>
        <div class="vo-prog-wrap">
          <div class="vo-prog-track"><div class="vo-prog-fill" style="width:${pct}%;background:${barColor};"></div></div>
          <span class="vo-prog-pct">${pct}%</span>
        </div>`;
      div.onclick = () => selectEntity(ent.id);
      bubblesLayer.appendChild(div);
    });
  }

  function positionBubbles() {
    const stageW = bubblesLayer.clientWidth || 800;
    const stageH = bubblesLayer.clientHeight || 590;
    const nodes = Array.from(bubblesLayer.children);
    const items = [];

    for (let i = 0; i < nodes.length; i++) {
      const el = nodes[i];
      const ent = entities.find(e => e.id === el.dataset.id);
      if (!ent) continue;
      el.style.display = 'block';
      const p = iso(ent.gx, ent.gy, 42);
      const w = el.offsetWidth || 100;
      const h = el.offsetHeight || 22;
      const isSelected = ent.id === selectedId;
      const isWalking = ent.waypoints && ent.waypoints.length > 0;
      el.style.zIndex = isSelected ? '25' : (isWalking ? '15' : '5');
      items.push({
        el,
        x: Math.max(w / 2 + 6, Math.min(stageW - w / 2 - 6, p.x)),
        y: Math.max(h + 6, Math.min(stageH - 6, p.y)),
        w,
        h,
        priority: isSelected ? 2 : (isWalking ? 1 : 0)
      });
    }

    // Sort top-to-bottom so collision resolution nudges bubbles cleanly apart
    items.sort((a, b) => a.y - b.y);
    for (let i = 0; i < items.length; i++) {
      const a = items[i];
      for (let j = 0; j < i; j++) {
        const b = items[j];
        const overlapX = (a.w + b.w) / 2 + 4 - Math.abs(a.x - b.x);
        const overlapY = Math.max(a.h, b.h) + 3 - Math.abs(a.y - b.y);
        if (overlapX > 0 && overlapY > 0) {
          if (b.y - overlapY >= b.h + 6) {
            b.y -= overlapY;
          } else {
            const shift = (b.x <= a.x ? -1 : 1) * Math.min(48, overlapX);
            b.x = Math.max(b.w / 2 + 6, Math.min(stageW - b.w / 2 - 6, b.x + shift));
          }
        }
      }
    }

    for (let i = 0; i < items.length; i++) {
      items[i].el.style.left = items[i].x + 'px';
      items[i].el.style.top = items[i].y + 'px';
    }
  }

  function renderFrame() {
    animTick++;
    updateMovement();

    ctx.clearRect(0, 0, canvas.width, canvas.height);
    drawFloor();

    // Olive partition wall near AI Secretary (like reference image)
    drawIsoBox(2.8, 0.5, 0.25, 3.0, 26, '#849B64', '#6A804D', '#56693D');

    // Animated Data Streams & Walking Dust
    drawDataStreams();
    drawParticles();

    // Desks
    AI_DESKS.forEach((d, idx) => drawDesk(d.gx, d.gy, false, idx));
    drawDesk(10.7, 2.2, true, 99); // Executive Desk
    drawMeetingTable();
    drawLounge();

    // Plants
    drawPlant(0.8, 1.0);
    drawPlant(0.8, 8.8);
    drawPlant(4.2, 9.6);
    drawPlant(13.2, 1.0);
    drawPlant(8.2, 11.1);

    // Depth-sorted Avatars
    const sorted = [...entities].sort((a, b) => (a.gx + a.gy) - (b.gx + b.gy));
    sorted.forEach(drawAvatar);

    // Frosted Glass Partitions (Executive Room & Meeting Room)
    drawGlassPartition(8.0, 0.1, 8.0, 4.9, 44);
    drawGlassPartition(8.0, 4.9, 13.8, 4.9, 44);
    drawGlassPartition(8.8, 5.2, 8.8, 10.8, 42);

    positionBubbles();
    requestAnimationFrame(renderFrame);
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  function selectEntity(id) {
    selectedId = id;
    const ent = entities.find(e => e.id === id);
    if (!ent) return;

    rebuildBubbles();
    document.getElementById('inspIcon').style.background = ent.shirt || '#D71920';
    document.getElementById('inspIcon').innerHTML = ent.type === 'ai' ? `<i class="fa-solid ${ent.icon || 'fa-robot'}"></i>` : '<i class="fa-solid fa-user-tie"></i>';
    document.getElementById('inspName').textContent = ent.name;
    document.getElementById('inspRole').textContent = ent.role;
    document.getElementById('inspBubble').textContent = ent.bubble;

    const pct = Math.max(0, Math.min(100, Number(ent.progress || 0)));
    const pColor = progressColor(pct, ent.type);
    const pctBadge = document.getElementById('inspProgressPct');
    const pBar = document.getElementById('inspProgressBar');
    pctBadge.textContent = pct + '%';
    pctBadge.style.backgroundColor = pColor;
    pBar.style.width = pct + '%';
    pBar.style.backgroundColor = pColor;
    document.getElementById('inspProgressLabel').textContent = ent.progress_label || '';

    const itemsBox = document.getElementById('inspWorkItems');
    if (ent.work_items && ent.work_items.length) {
      itemsBox.innerHTML = '<div class="fw-semibold text-muted mb-1" style="font-size:0.72rem;">Pekerjaan Terkait:</div>' +
        ent.work_items.map(wi => `
          <div class="p-2 mb-2 rounded border bg-body-tertiary">
            <div class="d-flex justify-content-between align-items-center" style="font-size:0.74rem;">
              <a href="${wi.url}" class="text-truncate fw-semibold text-body text-decoration-none me-1">${escapeHtml(wi.title)}</a>
              <span class="badge bg-light text-dark border text-capitalize flex-shrink-0">${wi.status ? escapeHtml(wi.status) + ' • ' : ''}${wi.progress}%</span>
            </div>
            <div class="progress mt-1" style="height:4px;">
              <div class="progress-bar" style="width:${wi.progress}%;background:${progressColor(wi.progress, ent.type)};"></div>
            </div>
            ${(wi.download_doc_url || wi.download_pdf_url) ? `
            <div class="d-flex flex-wrap gap-1 mt-2">
              ${wi.download_doc_url ? `<a href="${wi.download_doc_url}" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size:0.68rem;"><i class="fa-solid fa-file-word me-1"></i>Unduh Word</a>` : ''}
              ${wi.download_pdf_url ? `<a href="${wi.download_pdf_url}" target="_blank" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:0.68rem;"><i class="fa-solid fa-file-pdf me-1"></i>PDF</a>` : ''}
              <a href="${wi.url}" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:0.68rem;">Buka</a>
            </div>` : ''}
          </div>`).join('');
    } else {
      itemsBox.innerHTML = '';
    }

    document.getElementById('inspMeta').textContent = ent.type === 'ai'
      ? `Total Eksekusi: ${ent.total_runs} • Terakhir aktif: ${ent.last_active}`
      : `Aktivitas terakhir: ${ent.last_active}`;

    const actBox = document.getElementById('inspActions');
    actBox.innerHTML = '';

    if (ent.type === 'ai') {
      actBox.insertAdjacentHTML('beforeend', `<a href="${ent.chat_url}" class="btn btn-ai btn-sm"><i class="fa-solid fa-comments me-1"></i>Chat dengan ${escapeHtml(ent.name)}</a>`);
      actBox.insertAdjacentHTML('beforeend', `<a href="${ent.profile_url}" class="btn btn-outline-secondary btn-sm">Profil &amp; Riwayat Agen</a>`);
    }

    const btnExec = document.createElement('button');
    btnExec.className = 'btn btn-outline-danger btn-sm';
    btnExec.innerHTML = '<i class="fa-solid fa-person-walking me-1"></i>Panggil ke Ruang Kepala Bagian';
    btnExec.onclick = () => sendEntityTo(ent.id, 'executive', 'Menuju Ruang Kepala Bagian');
    actBox.appendChild(btnExec);

    const btnMeet = document.createElement('button');
    btnMeet.className = 'btn btn-outline-primary btn-sm';
    btnMeet.innerHTML = '<i class="fa-solid fa-handshake me-1"></i>Panggil ke Ruang Rapat';
    btnMeet.onclick = () => sendEntityTo(ent.id, 'meeting', 'Menuju Ruang Rapat');
    actBox.appendChild(btnMeet);

    const btnHome = document.createElement('button');
    btnHome.className = 'btn btn-light border btn-sm';
    btnHome.innerHTML = '<i class="fa-solid fa-chair me-1"></i>Kembali ke Meja Kerja';
    btnHome.onclick = () => sendEntityTo(ent.id, 'home', ent.type === 'ai' ? 'Kembali bekerja di meja' : 'Kembali ke meja kerja');
    actBox.appendChild(btnHome);
  }

  function renderEntityList() {
    const list = document.getElementById('voEntityList');
    list.innerHTML = '';
    entities.forEach(ent => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'list-group-item list-group-item-action px-1 py-2 bg-transparent d-flex justify-content-between align-items-center small';
      const pct = Math.max(0, Math.min(100, Number(ent.progress || 0)));
      btn.innerHTML = `<span class="text-truncate me-1"><span class="vo-dot ${ent.status}"></span><strong>${escapeHtml(ent.name)}</strong></span><span class="badge bg-light text-dark border">${pct}%</span>`;
      btn.onclick = () => selectEntity(ent.id);
      list.appendChild(btn);
    });
  }

  // Click detection on canvas
  canvas.addEventListener('click', (e) => {
    const rect = canvas.getBoundingClientRect();
    const mx = e.clientX - rect.left;
    const my = e.clientY - rect.top;
    let closest = null, bestD = 32;
    entities.forEach(ent => {
      const p = iso(ent.gx, ent.gy, 22);
      const d = Math.hypot(p.x - mx, p.y - my);
      if (d < bestD) { bestD = d; closest = ent; }
    });
    if (closest) selectEntity(closest.id);
  });

  // Buttons
  const btnToggleBubbles = document.getElementById('btnToggleBubbles');
  btnToggleBubbles.addEventListener('click', () => {
    showAllBubbles = !showAllBubbles;
    btnToggleBubbles.innerHTML = showAllBubbles
      ? '<i class="fa-regular fa-comment-dots me-1"></i>Mode Ringkas'
      : '<i class="fa-regular fa-comment-dots me-1"></i>Detail Semua';
    rebuildBubbles();
  });

  document.getElementById('btnResetPositions').addEventListener('click', () => {
    entities.forEach(ent => {
      ent.autoBusy = false;
      ent.carrying = '';
      if (ent.originalBubble) ent.bubble = ent.originalBubble;
      sendEntityTo(ent.id, 'home', ent.originalBubble, true, '');
    });
  });

  const btnAuto = document.getElementById('btnToggleAutoActivity');
  if (btnAuto) {
    btnAuto.addEventListener('click', () => {
      autoActivityEnabled = !autoActivityEnabled;
      btnAuto.className = autoActivityEnabled
        ? 'btn btn-success btn-sm shadow-sm'
        : 'btn btn-outline-secondary btn-sm shadow-sm';
      btnAuto.innerHTML = autoActivityEnabled
        ? '<i class="fa-solid fa-bolt me-1"></i>Auto Aktivitas: ON'
        : '<i class="fa-solid fa-pause me-1"></i>Auto Aktivitas: OFF';
    });
  }

  function runAutonomousActivity() {
    if (!autoActivityEnabled || entities.length === 0) return;
    const movingCount = entities.filter(e => e.autoBusy || (e.waypoints && e.waypoints.length > 0)).length;
    if (movingCount >= 3) return;

    const idle = entities.filter(e => !e.autoBusy && (!e.waypoints || e.waypoints.length === 0));
    if (!idle.length) return;

    const ent = idle[Math.floor(Math.random() * idle.length)];
    const scenarios = ent.type === 'ai'
      ? [
          { dest: 'executive', bubble: 'Menyerahkan laporan ke Pimpinan', carrying: 'doc' },
          { dest: 'meeting', bubble: 'Koordinasi tugas di Ruang Rapat', carrying: 'doc' },
          { dest: 'lounge', bubble: 'Sinkronisasi data Posko & UDD', carrying: 'sync' }
        ]
      : [
          { dest: 'meeting', bubble: 'Koordinasi tim di Ruang Rapat', carrying: 'doc' },
          { dest: 'lounge', bubble: 'Rehat kopi sejenak di Lounge', carrying: 'coffee' },
          { dest: ent.is_head ? 'meeting' : 'executive', bubble: ent.is_head ? 'Meninjau progres rapat' : 'Laporan progres ke Pimpinan', carrying: 'doc' }
        ];
    const pick = scenarios[Math.floor(Math.random() * scenarios.length)];
    ent.autoBusy = true;
    sendEntityTo(ent.id, pick.dest, pick.bubble, true, pick.carrying);

    setTimeout(() => {
      if (!entities.includes(ent)) return;
      sendEntityTo(ent.id, 'home', ent.originalBubble || ent.bubble, true, '');
      setTimeout(() => {
        ent.autoBusy = false;
        ent.carrying = '';
        if (ent.originalBubble) ent.bubble = ent.originalBubble;
        rebuildBubbles();
      }, 2800);
    }, 6500 + Math.floor(Math.random() * 3000));
  }

  setTimeout(runAutonomousActivity, 1500);
  setInterval(runAutonomousActivity, 4500);

  document.getElementById('btnSimulateOrch').addEventListener('click', () => {
    const j = entities.find(e => e.slug === 'ai-journalist');
    const s = entities.find(e => e.slug === 'ai-social-media');
    const c = entities.find(e => e.slug === 'ai-creative-designer');
    const animateProgress = (ent, target) => {
      if (!ent) return;
      ent.progress = 20;
      ent.status = 'working';
      rebuildBubbles();
      let step = 20;
      const timer = setInterval(() => {
        step += 20;
        ent.progress = Math.min(target, step);
        rebuildBubbles();
        if (selectedId === ent.id) selectEntity(ent.id);
        if (step >= target) clearInterval(timer);
      }, 900);
    };
    if (j) { sendEntityTo(j.id, 'meeting', 'Menyusun draft berita 5W+1H'); animateProgress(j, 100); }
    if (s) setTimeout(() => { sendEntityTo(s.id, 'meeting', 'Menyiapkan caption & Reels'); animateProgress(s, 100); }, 500);
    if (c) setTimeout(() => { sendEntityTo(c.id, 'executive', 'Mengantar konsep poster ke Kabag'); animateProgress(c, 100); }, 1000);
    PMI.toast('info', 'Simulasi AI Orchestrator: AI Journalist, AI Social Media & AI Creative Designer sedang berkolaborasi!');
  });

  async function refreshState() {
    const res = await PMI.api('/api/virtual-office/state', { method: 'GET' });
    if (res.success && res.data) {
      document.getElementById('hudAgents').textContent = res.data.hud.online_agents;
      document.getElementById('hudTasks').textContent = res.data.hud.active_tasks;
      document.getElementById('hudNews').textContent = res.data.hud.pending_news;
      document.getElementById('hudTime').textContent = res.data.server_time;
      buildEntities(res.data);
    }
  }
  document.getElementById('btnRefreshVo').addEventListener('click', refreshState);

  // Update My Live Status
  document.getElementById('myStatusForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const text = document.getElementById('myStatusInput').value.trim();
    const room = document.getElementById('myRoomSelect').value;
    if (!text) return;
    const res = await PMI.api('/api/virtual-office/status', {
      method: 'POST',
      body: { status_text: text, room }
    });
    if (res.success) {
      PMI.toast('success', 'Status & posisi Anda diperbarui!');
      sendEntityTo('user-' + currentUserId, room === 'desk' ? 'home' : room, text);
      document.getElementById('myStatusInput').value = '';
    } else {
      PMI.toast('error', res.message || 'Gagal memperbarui status.');
    }
  });

  window.addEventListener('resize', resizeCanvas);
  resizeCanvas();
  buildEntities(initialData);
  renderFrame();
  setInterval(refreshState, 15000);
})();
</script>
