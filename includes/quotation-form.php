<?php
// The quotation for one request, on the expert's page (pages/my-requests-expert.php): what
// became of the last one, and the form for the first or the next. my-requests-expert.js adds
// the rows, sums them up and sends them. The page sets $id, $req, $customer and $quotation.
$answer = $quotation['status'] ?? null;
$parts  = $quotation['items'] ?? [];
$parts  = $parts ?: [['description' => '', 'amount' => '']];
$price  = $quotation ? ringgit((float) $quotation['total']) : '';
$time   = durationText($quotation['estimated_duration'] ?? '');
?>
<div class="request-quotation">
  <?php if ($answer === 'sent'): ?>
    <p>
      <?php echo $quotation['sent_at'] ? 'You sent a quotation on ' . shortDay((int) $quotation['sent_at']) : 'You sent a quotation'; ?>:
      <strong><?php echo $price; ?></strong><?php echo $time !== '' ? ', ' . e($time) : ''; ?>.
      <?php echo e($customer); ?> hasn’t answered yet.
    </p>
  <?php elseif ($answer === 'declined'): ?>
    <p>
      <?php echo e($customer); ?> declined your quotation of <strong><?php echo $price; ?></strong><?php echo $quotation['declined_at'] ? ' on ' . shortDay((int) $quotation['declined_at']) : ''; ?>.
    </p>
    <?php if ($quotation['decline_reason'] !== null): ?>
      <p class="request-notes">Reason: <?php echo nl2br(e($quotation['decline_reason'])); ?></p>
    <?php endif; ?>
  <?php endif; ?>

  <details class="quotation-box">
    <summary>
      <?php echo $answer === null ? 'Send a quotation' : ($answer === 'sent' ? 'Change your quotation' : 'Send a new quotation'); ?>
      <?php echo icon('chevron-down'); ?>
    </summary>

    <form class="quotation-form" method="post" action="api/send-quotation.php" novalidate data-parts="<?php echo QUOTATION_ITEMS; ?>">
      <?php // The version that this page knows: the server refuses the form if there is a newer one ?>
      <input type="hidden" name="request_id" value="<?php echo $id; ?>">
      <input type="hidden" name="based_on" value="<?php echo (int) ($quotation['version'] ?? 0); ?>">

      <fieldset>
        <legend class="form-legend">What you’ll do, and what each part costs</legend>
        <ul class="quotation-items">
          <?php foreach ($parts as $i => $part): ?>
            <li class="quotation-item">
              <div class="form-field">
                <label class="field-label" for="part-<?php echo "$id-$i"; ?>">Repair</label>
                <input class="field" type="text" id="part-<?php echo "$id-$i"; ?>" name="description[]" maxlength="<?php echo QUOTATION_LENGTHS['description']; ?>" autocomplete="off" value="<?php echo e($part['description']); ?>" aria-describedby="part-error-<?php echo "$id-$i"; ?>">
                <span class="field-error" id="part-error-<?php echo "$id-$i"; ?>"></span>
              </div>
              <div class="form-field">
                <label class="field-label" for="amount-<?php echo "$id-$i"; ?>">Amount in RM</label>
                <input class="field" type="text" inputmode="decimal" id="amount-<?php echo "$id-$i"; ?>" name="amount[]" maxlength="12" autocomplete="off" value="<?php echo $part['amount'] === '' ? '' : e(preg_replace('/\.00$/', '', $part['amount'])); ?>" aria-describedby="amount-error-<?php echo "$id-$i"; ?>">
                <span class="field-error" id="amount-error-<?php echo "$id-$i"; ?>"></span>
              </div>
              <button type="button" class="remove-item" aria-label="Remove this part"><?php echo icon('close'); ?></button>
            </li>
          <?php endforeach; ?>
        </ul>
        <button type="button" class="btn btn-quiet add-item"><?php echo icon('plus'); ?> Add a part</button>
      </fieldset>

      <div class="form-field quotation-time">
        <label class="field-label" for="time-<?php echo $id; ?>">Estimated repair time</label>
        <input class="field" type="text" id="time-<?php echo $id; ?>" name="estimated_duration" maxlength="<?php echo QUOTATION_LENGTHS['estimated_duration']; ?>" placeholder="e.g. 3-5 days" autocomplete="off" value="<?php echo e(durationText($quotation['estimated_duration'] ?? $req['estimated_duration'])); ?>" aria-describedby="time-error-<?php echo $id; ?>">
        <span class="field-error" id="time-error-<?php echo $id; ?>"></span>
      </div>

      <p class="quotation-total">Total <output><?php echo $price ?: "RM\u{a0}0"; ?></output></p>
      <p class="field-note">You can start once <?php echo e($customer); ?> has accepted it. The two of you arrange the payment in the chat.</p>

      <div class="form-actions">
        <button type="submit" class="btn btn-main">Send quotation</button>
        <p class="field-error quotation-error" role="alert"></p>
      </div>
    </form>
  </details>
</div>
