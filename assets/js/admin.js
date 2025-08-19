(function($){
    let running = false;
    let polling = false;

    function setRunningState(isRunning){
        running = isRunning === 'yes' || isRunning === true;
        const $btn = $('#wcsaa-start');
        if(!$btn.length) return;
        $btn.attr('data-running', running ? 'yes' : 'no');
        $btn.text(running ? wcsaa.strings.stop : wcsaa.strings.start);
    }

    function updateStats(stats){
        if(!stats) return;
        $('#wcsaa-stat-total').text(stats.total || 0);
        $('#wcsaa-stat-success').text(stats.success || 0);
        $('#wcsaa-stat-error').text(stats.error || 0);
        $('#wcsaa-stat-products').text(stats.products || 0);
    }

    function updateTable(html){
        $('#wcsaa-reviews-tbody').html(html || '');
    }

    function fetchDashboard(){
        return $.post(wcsaa.ajax_url, { action: 'wcsaa_get_dashboard', nonce: wcsaa.nonce })
            .done(function(res){
                if(res && res.success){
                    setRunningState(res.data.running);
                    updateStats(res.data.stats);
                    updateTable(res.data.rows_html);
                }
            });
    }

    function fetchBalance(){
        return $.post(wcsaa.ajax_url, { action: 'wcsaa_get_balance', nonce: wcsaa.nonce })
            .done(function(res){
                if(res && res.success){
                    $('#wcsaa-balance').text(res.data.balance);
                } else if(res && res.data && res.data.message){
                    $('#wcsaa-balance').text(res.data.message);
                }
            })
            .fail(function(){ $('#wcsaa-balance').text('N/A'); });
    }

    function pollOnce(){
        if(!running){ polling = false; return; }
        $.post(wcsaa.ajax_url, { action: 'wcsaa_generate_batch', nonce: wcsaa.nonce })
            .done(function(res){
                if(res && res.success){
                    if(res.data){
                        setRunningState(res.data.running);
                        updateStats(res.data.stats);
                        updateTable(res.data.rows_html);
                    }
                }
            })
            .always(function(){
                if(running){
                    setTimeout(pollOnce, 1500);
                } else {
                    polling = false;
                }
            });
    }

    function ensurePolling(){
        if(running && !polling){
            polling = true;
            pollOnce();
        }
    }

    $(document).on('click', '#wcsaa-start', function(e){
        e.preventDefault();
        $.post(wcsaa.ajax_url, { action: 'wcsaa_toggle_generation', nonce: wcsaa.nonce })
            .done(function(res){
                if(res && res.success){
                    setRunningState(res.data.running);
                    if(res.data.running === 'yes'){
                        ensurePolling();
                    }
                }
            });
    });

    $(document).on('click', '#wcsaa-rollback', function(e){
        e.preventDefault();
        if(!confirm(wcsaa.strings.confirmRollback)) return;
        $.post(wcsaa.ajax_url, { action: 'wcsaa_rollback', nonce: wcsaa.nonce })
            .done(function(res){
                if(res && res.success){
                    setRunningState('no');
                    updateStats(res.data.stats);
                    updateTable(res.data.rows_html);
                }
            });
    });

    $(document).on('click', '.wcsaa-delete', function(e){
        e.preventDefault();
        if(!confirm(wcsaa.strings.confirmDelete)) return;
        const id = $(this).data('comment-id');
        if(!id) return;
        $.post(wcsaa.ajax_url, { action: 'wcsaa_delete_comment', nonce: wcsaa.nonce, comment_id: id })
            .done(function(res){
                if(res && res.success){
                    updateStats(res.data.stats);
                    updateTable(res.data.rows_html);
                }
            });
    });

    $(function(){
        // Initial load
        fetchDashboard();
        fetchBalance();
        // If running from backend state, start polling
        const initialRunning = $('#wcsaa-start').attr('data-running');
        setRunningState(initialRunning);
        ensurePolling();
    });
})(jQuery);
