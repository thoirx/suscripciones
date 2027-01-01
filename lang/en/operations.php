<?php

/* Nota de aprendizaje. Mensajes en inglés para estados de cola, confirmación y resultados agregados. */

return [
    'title'=>'Operations', 'description'=>'Track email delivery and scheduled jobs.',
    'audit'=>'View audit log', 'sent'=>'Emails delivered', 'retry'=>'Awaiting retry',
    'healthy'=>'Healthy jobs in 24 h', 'queue'=>'Email queue', 'queue_details'=>'Email queue details',
    'progress'=>':percent% · :sent of :total messages delivered', 'no_mail'=>'No deliveries have been recorded yet.',
    'retry-email'=>'Retry pending emails', 'cycle'=>'Request cycle', 'scheduler'=>'Scheduler',
    'scheduler_state'=>'Last heartbeat: :last. Next cycle: :next.',
    'unknown'=>'No record', 'no_prediction'=>'No forecast', 'history'=>'View history', 'details'=>'View detail',
    'columns'=>['job'=>'Job','frequency'=>'Frequency','last'=>'Last run','duration'=>'Duration','status'=>'Status','action'=>'Action'],
    'jobs'=>['cycle'=>'Generate reminders','email'=>'Deliver email','telegram'=>'Deliver Telegram','worker'=>'Process the queue','monitor'=>'Record heartbeat'],
    'frequencies'=>['cycle'=>'Every 5 minutes','deliveries'=>'During the cycle','minute'=>'Every minute','monitor'=>'Every 5 minutes'],
    'statuses'=>['queued'=>'Queued','running'=>'Running','completed'=>'Completed','cancelled'=>'Cancelled',
        'uncertain'=>'Needs reconciliation','failed'=>'Errors recorded','pending'=>'Pending',
        'retry'=>'Retries','sending'=>'In progress','sent'=>'Delivered','skipped'=>'Skipped','created'=>'Created',
        'no_signal'=>'No recent signal','observed'=>'Recent heartbeat','inactive'=>'Disabled','unknown'=>'No record'],
    'results'=>['queued'=>'Job reserved. The scheduler will pick it up.', 'existing'=>'This job is already reserved.',
        'stale'=>'The time window changed. Confirm using the refreshed form.', 'busy'=>'A job is already active.',
        'empty'=>'No email deliveries are eligible for retry.', 'disabled'=>'Operations are disabled.'],
    'confirm'=>'I confirm that I want to reserve this job.', 'submit'=>'Confirm',
    'cycle_description'=>'Reserve a cycle using current preferences and policies. The work runs in the background.',
    'retry_description'=>'Reserve a bounded batch of due email retries. Preferences and deliveries awaiting reconciliation are preserved.',
    'source'=>['manual'=>'Requested in the panel','scheduler'=>'Scheduler'],
    'no_history'=>'No runs have been recorded yet.', 'last_failure'=>'Most recent queue failure',
    'queue_failures'=>'Failures recorded by the worker', 'pending_jobs'=>'Pending jobs', 'running_jobs'=>'Reserved jobs',
    'failure_detail'=>'The panel shows operational states and counts.',
];
