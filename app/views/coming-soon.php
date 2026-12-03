<?php
/** @var array{label:string, summary:string} $item */
use SmartCampus\App\View;
?>
<h1><?= View::e($item['label']) ?></h1>
<p class="muted"><?= View::e($item['summary']) ?></p>

<div class="panel">
    <p><span class="tag">Coming soon</span></p>
    <p>This page is being built for the new SmartCampus system.</p>
    <p>Until it is ready, please use the current system.</p>
    <p><a class="button" href="/login.php">Open the current system</a></p>
</div>
