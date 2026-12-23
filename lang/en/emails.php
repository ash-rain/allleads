<?php

return [
    // Campaigns
    'campaign_resource_label' => 'Campaign',
    'campaign_resource_label_plural' => 'Campaigns',
    'campaign_nav_label' => 'Campaigns',
    'campaign_field_name' => 'Campaign Name',
    'campaign_field_status' => 'Status',
    'campaign_field_optional' => 'Campaign (optional)',
    'campaign_field_lead_count' => 'Leads',
    'campaign_field_created_by' => 'Created By',
    'campaign_status_pending' => 'Pending',
    'campaign_status_running' => 'Running',
    'campaign_status_completed' => 'Completed',
    'campaign_status_failed' => 'Failed',

    // Drafts
    'draft_resource_label' => 'Draft',
    'draft_resource_label_plural' => 'Drafts',
    'draft_field_subject' => 'Subject',
    'draft_field_body' => 'Body',
    'draft_field_status' => 'Status',
    'draft_field_send_at' => 'Scheduled Send',
    'draft_field_version' => 'Version',
    'draft_status_pending' => 'Pending',
    'draft_status_draft' => 'Draft',
    'draft_status_approved' => 'Approved',
    'draft_status_queued_for_send' => 'Queued',
    'draft_status_sent' => 'Sent',
    'draft_status_failed' => 'Failed',
    'draft_action_approve' => 'Approve',
    'draft_action_regenerate' => 'Regenerate',
    'draft_action_refine' => 'Refine with AI',
    'draft_action_send_now' => 'Send Now',
    'draft_action_restore_version' => 'Restore this version',
    'draft_action_delete' => 'Delete Draft',
    'draft_reviewing' => 'Reviewing draft',
    'draft_version_history' => 'Version History',
    'draft_refinement_prompt' => 'What should be improved?',
    'draft_deleted' => 'Draft deleted.',
    'draft_delete_confirm' => 'Are you sure you want to delete this draft? This cannot be undone.',

    // Threads / Conversations
    'thread_resource_label' => 'Conversation',
    'thread_resource_label_plural' => 'Conversations',
    'thread_field_status' => 'Status',
    'thread_status_open' => 'Open',
    'thread_status_replied' => 'Replied',
    'thread_status_closed' => 'Closed',

    // Messages
    'message_role_outbound' => 'Sent',
    'message_role_inbound' => 'Received',
    'message_field_sender' => 'From',
    'message_field_subject' => 'Subject',
    'message_field_body' => 'Message',
    'message_field_sent_at' => 'Date',
    'message_source_brevo' => 'Brevo',
    'message_source_manual' => 'Manual',

    // Sender settings
    'settings_label' => 'Email Settings',
    'settings_field_sender_name' => 'Sender Name',
    'settings_field_sender_email' => 'Sender Email',
    'settings_field_reply_to' => 'Reply-To',
    'settings_field_default_cc' => 'Default CC',
    'settings_field_default_bcc' => 'Default BCC',
    'settings_field_header_image' => 'Header Image',
    'settings_field_signature' => 'Signature',

    // Actions
    'action_generate' => 'Generate Email',
    'action_send' => 'Send Email',
    'action_view_thread' => 'View Conversation',
    'recipient_email' => 'Recipient Email',
    'email_not_configured' => 'Email is not configured for this business.',
    'configure_email' => 'Configure Email',
    'configure_email_body' => 'Connect Brevo before composing or sending email from this lead.',
    'generate_queued' => 'Your email draft is being generated. It will appear here once ready.',
    'draft_generating' => 'Generating email draft...',
    'draft_generating_hint' => 'This may take up to a minute with free AI models.',

    // DraftEditor status messages
    'draft_saved' => 'Draft saved.',
    'draft_already_sent' => 'This draft has already been sent.',
    'draft_queued_for_send' => 'Email queued for sending.',
    'draft_version_restored' => 'Restored to version :version.',
];
