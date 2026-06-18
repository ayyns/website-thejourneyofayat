<?php
/**
 * Konfigurasi Supabase
 * Nilai diambil dari Environment Variables Railway
 */

// URL Project Supabase
define('SUPABASE_URL', getenv('SUPABASE_URL') ?: 'https://zafyfsoyhezhtxxiwwsy.supabase.co');

// Supabase Anon (Public) Key
define('SUPABASE_KEY', getenv('SUPABASE_KEY') ?: 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6InphZnlmc295aGV6aHR4eGl3d3N5Iiwicm9sZSI6ImFub24iLCJpYXQiOjE3NzgyOTI2NDQsImV4cCI6MjA5Mzg2ODY0NH0.fWV8KJc6FiyIVZJPVLp3EULLYHH8O_8f5TBCFAYDTqQ');

// Timezone
date_default_timezone_set('Asia/Jakarta');
