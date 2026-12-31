<?php
// The calendar of a date field, on Request a repair and My requests: below the field, or a
// sheet at the bottom of a phone (assets/js/date-picker.js, assets/css/request-fields.css).
?>
<dialog class="calendar" id="calendar" aria-labelledby="calendarName">
    <div class="calendar-box">
        <div class="calendar-head">
            <h2 id="calendarName">Preferred date</h2>
            <button type="button" id="closeCalendar" aria-label="Close"><?php echo icon('close'); ?></button>
        </div>
        <div class="calendar-body">
            <div class="calendar-month">
                <button type="button" id="earlierMonth" aria-label="Previous month"><?php echo icon('chevron-left'); ?></button>
                <h3 id="calendarMonth" aria-live="polite"></h3>
                <button type="button" id="laterMonth" aria-label="Next month"><?php echo icon('chevron-right'); ?></button>
            </div>
            <table role="grid" aria-labelledby="calendarMonth">
                <thead>
                    <tr>
                        <?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $weekday): ?>
                            <th scope="col" abbr="<?php echo $weekday; ?>"><?php echo substr($weekday, 0, 3); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody id="calendarDays"></tbody>
            </table>
        </div>
        <div class="calendar-actions">
            <button type="button" id="clearDate">Clear</button>
            <button type="button" class="btn btn-main" id="applyDate">Apply</button>
        </div>
    </div>
</dialog>
