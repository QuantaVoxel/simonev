<?php
// Helper penyimpanan berkas lampiran per butir dokumen Yanfaskes (FKTP & FKRTL).
const RK_BERKAS_DIR = __DIR__ . '/uploads/berkas';
const RK_BERKAS_MAX_BYTES = 15728640; // 15 MB per berkas
const RK_BERKAS_EXT = [
    'pdf'  => 'application/pdf',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];

function rk_berkas_ensure(PDO $pdo): void {
    static $ready = false;
    if ($ready) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS rk_berkas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        faskes_id INT NOT NULL,
        jenis ENUM('FKTP','FKRTL') NOT NULL,
        item_id INT NOT NULL,
        nama_asli VARCHAR(255) NOT NULL,
        nama_file VARCHAR(255) NOT NULL,
        mime_type VARCHAR(100) NOT NULL DEFAULT 'application/octet-stream',
        ukuran INT UNSIGNED NOT NULL DEFAULT 0,
        diunggah_oleh INT UNSIGNED NULL,
        diunggah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_rk_berkas_item (faskes_id, jenis, item_id),
        CONSTRAINT fk_rk_berkas_f FOREIGN KEY (faskes_id) REFERENCES rk_faskes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!is_dir(RK_BERKAS_DIR)) {
        @mkdir(RK_BERKAS_DIR, 0755, true);
    }
    $ht = RK_BERKAS_DIR . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
    }
    $idx = RK_BERKAS_DIR . '/index.php';
    if (!is_file($idx)) {
        @file_put_contents($idx, "<?php http_response_code(403);\n");
    }
    $ready = true;
}

function rk_berkas_list(PDO $pdo, int $faskesId, string $jenis): array {
    rk_berkas_ensure($pdo);
    $st = $pdo->prepare('SELECT id, item_id, nama_asli, mime_type, ukuran, diunggah_pada FROM rk_berkas WHERE faskes_id=? AND jenis=? ORDER BY id');
    $st->execute([$faskesId, $jenis]);
    $map = [];
    foreach ($st as $r) {
        $map[(int)$r['item_id']][] = $r;
    }
    return $map;
}

function rk_berkas_format_size(int $bytes): string {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    if ($bytes >= 1024) return max(1, (int)round($bytes / 1024)) . ' KB';
    return $bytes . ' B';
}

function rk_berkas_render_box(int $itemId, array $files): string {
    $html = '<div class="rk-files" data-item-id="' . $itemId . '">';
    $html .= '<div class="rk-file-list">';
    foreach ($files as $fl) {
        $bid = (int)$fl['id'];
        $nama = e($fl['nama_asli']);
        $uk = rk_berkas_format_size((int)$fl['ukuran']);
        $href = 'berkas.php?action=lihat&id=' . $bid;
        $html .= '<div class="rk-file-chip" data-file-id="' . $bid . '">'
               . '<a href="' . e($href) . '" target="_blank" rel="noopener" class="rk-file-link" title="' . $nama . ' (' . e($uk) . ')">'
               . '<span class="rk-file-name">' . $nama . '</span>'
               . '<span class="rk-file-size">' . e($uk) . '</span></a>'
               . '<button type="button" class="rk-file-del" data-file-id="' . $bid . '" title="Hapus berkas" aria-label="Hapus ' . $nama . '">&times;</button>'
               . '</div>';
    }
    $html .= '</div>';
    $html .= '<button type="button" class="btn btn-sm btn-outline-primary rk-btn-upload" data-item-id="' . $itemId . '">Upload Berkas</button>';
    $html .= '</div>';
    return $html;
}

function rk_berkas_script(int $faskesId, string $jenis): string {
    $cfg = json_encode([
        'faskesId' => $faskesId,
        'jenis' => $jenis,
        'csrf' => csrf_token(),
        'maxBytes' => RK_BERKAS_MAX_BYTES,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return <<<HTML
<input type="file" id="rkFilePicker" class="d-none" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx">
<script>
(function () {
  const CFG = $cfg;
  const picker = document.getElementById('rkFilePicker');
  let targetBox = null;
  let targetBtn = null;

  function fmtSize(b) {
    if (b >= 1048576) return (b / 1048576).toFixed(1).replace('.', ',') + ' MB';
    if (b >= 1024) return Math.max(1, Math.round(b / 1024)) + ' KB';
    return b + ' B';
  }

  function addChip(box, file) {
    const list = box.querySelector('.rk-file-list');
    const chip = document.createElement('div');
    chip.className = 'rk-file-chip';
    chip.setAttribute('data-file-id', file.id);

    const a = document.createElement('a');
    a.href = 'berkas.php?action=lihat&id=' + encodeURIComponent(file.id);
    a.target = '_blank';
    a.rel = 'noopener';
    a.className = 'rk-file-link';
    const uk = fmtSize(Number(file.ukuran) || 0);
    a.title = file.nama_asli + ' (' + uk + ')';

    const spName = document.createElement('span');
    spName.className = 'rk-file-name';
    spName.textContent = file.nama_asli;

    const spSize = document.createElement('span');
    spSize.className = 'rk-file-size';
    spSize.textContent = uk;

    a.appendChild(spName);
    a.appendChild(spSize);

    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'rk-file-del';
    del.setAttribute('data-file-id', file.id);
    del.title = 'Hapus berkas';
    del.setAttribute('aria-label', 'Hapus ' + file.nama_asli);
    del.innerHTML = '&times;';

    chip.appendChild(a);
    chip.appendChild(del);
    list.appendChild(chip);
  }

  document.addEventListener('click', async function (ev) {
    const upBtn = ev.target.closest('.rk-btn-upload');
    if (upBtn) {
      targetBox = upBtn.closest('.rk-files');
      targetBtn = upBtn;
      picker.value = '';
      picker.click();
      return;
    }

    const delBtn = ev.target.closest('.rk-file-del');
    if (delBtn) {
      if (!confirm('Hapus berkas ini?')) return;
      const fid = delBtn.getAttribute('data-file-id');
      const chip = delBtn.closest('.rk-file-chip');
      delBtn.disabled = true;
      try {
        const fd = new FormData();
        fd.append('id', fid);
        fd.append('csrf', CFG.csrf);
        const res = await fetch('berkas.php?action=hapus', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-CSRF-Token': CFG.csrf, 'Accept': 'application/json' },
          body: fd
        });
        const j = await res.json();
        if (!res.ok || !j.ok) throw new Error(j.error || 'Gagal menghapus berkas.');
        if (chip) chip.remove();
      } catch (err) {
        alert(err && err.message ? err.message : 'Gagal menghapus berkas.');
        delBtn.disabled = false;
      }
    }
  });

  picker.addEventListener('change', async function () {
    const file = picker.files && picker.files[0];
    if (!file || !targetBox || !targetBtn) return;
    if (file.size > CFG.maxBytes) {
      alert('Ukuran file maksimal 15 MB.');
      return;
    }
    const itemId = targetBox.getAttribute('data-item-id');
    const prevText = targetBtn.textContent;
    targetBtn.disabled = true;
    targetBtn.textContent = 'Mengunggah...';
    try {
      const fd = new FormData();
      fd.append('faskes_id', CFG.faskesId);
      fd.append('jenis', CFG.jenis);
      fd.append('item_id', itemId);
      fd.append('csrf', CFG.csrf);
      fd.append('berkas', file);
      const res = await fetch('berkas.php?action=upload', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': CFG.csrf, 'Accept': 'application/json' },
        body: fd
      });
      const j = await res.json();
      if (!res.ok || !j.ok) throw new Error(j.error || 'Gagal mengunggah berkas.');
      addChip(targetBox, j.file);
    } catch (err) {
      alert(err && err.message ? err.message : 'Gagal mengunggah berkas.');
    } finally {
      targetBtn.disabled = false;
      targetBtn.textContent = prevText;
      targetBox = null;
      targetBtn = null;
    }
  });
})();
</script>
HTML;
}
