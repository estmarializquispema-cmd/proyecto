<?php

$titulo = 'Recomendaciones para ti';
$activo = 'mis_reservas';
require __DIR__ . '/../layout/header.php';
?>

<div class="page-head">
    <div class="container">
        <span class="eyebrow">Hechas para ti</span>
        <h1>Tus recomendaciones</h1>
        <p>Basadas en tu piel, tu tratamiento y cómo te fue con tus productos.</p>
    </div>
</div>

<section class="section" style="padding-top:2.5rem">
    <div class="container">
        <div class="reco-hero">
            <div>
                <h2>Tu piel mixta pide hidratación ligera</h2>
                <p>Con tu objetivo de luminosidad y sin alergias registradas, estos productos combinan bien con tu rutina y con el tratamiento que recibiste.</p>
                <div class="reco-tags">
                    <span>Piel mixta</span><span>Objetivo: luminosidad</span><span>Sin alergias</span>
                </div>
            </div>
            <div style="width:110px;opacity:.9"><?= lips() ?></div>
        </div>

        <div class="grid-3">
            <?php foreach (($recomendados ?? []) as $p): ?>
            <?php $imgRec = trim((string)($p['imagen_url'] ?? '')); ?>
            <?php $nombreProd = (string)($p['nombre_producto'] ?? $p['nombre'] ?? 'Producto'); ?>
            <article class="card">
                <div class="producto-img">
                    <?php if ($imgRec !== '' && archivo_existe($imgRec)): ?>
                        <img src="<?= e(url_archivo($imgRec)) ?>" alt="<?= e($nombreProd) ?>" style="width:100%;height:100%;object-fit:cover">
                    <?php else: ?>
                        <?= frasco() ?>
                    <?php endif; ?>
                    <span class="match"><?= (int)($p['afinidad'] ?? 80) ?>% para ti</span>
                </div>
                <div class="producto-body">
                    <span class="cat"><?= e($p['nombre_categoria'] ?? $p['categoria'] ?? 'Producto') ?></span>
                    <h3><?= e($nombreProd) ?></h3>
                    <p><?= e($p['motivo'] ?? '') ?></p>
                    <div class="producto-foot">
                        <span class="precio-lg"><?= bs($p['precio'] ?? 0) ?></span>
                        <a class="btn btn-primary btn-sm" href="<?= ruta('producto', ['id' => $p['id_producto'] ?? '']) ?>"><?= icon('eye', 16) ?> Ver</a>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../layout/footer.php'; ?>
