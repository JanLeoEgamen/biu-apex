/**
 * Audit log page (resources/views/audit-logs/index.blade.php): a read-only table, paged, sorted
 * and searched by the server.
 */
import { makeTable } from '../ui/table';

const start = () => {
    const tableElement = document.querySelector('#audit-logs-table');

    // The module stays loaded after you leave its page; there is nothing to wire elsewhere.
    if (!tableElement) {
        return;
    }

    makeTable(tableElement, {
        serverSide: true,
        searchDelay: 400,
        order: [[0, 'desc']],
        columns: [
            // Ordered by id: the same order as the time, with no ties.
            { data: 'created_at', name: 'id', searchable: false, className: 'whitespace-nowrap' },
            { data: 'actor', defaultContent: '—' },
            { data: 'action' },
            { data: 'subject', defaultContent: '', className: 'break-all' },
            { data: 'details', orderable: false, searchable: false, className: 'break-words text-xs' },
            { data: 'ip', defaultContent: '', className: 'hidden lg:table-cell' },
        ],
    });
};

// Once now, and again each time AJAX navigation (ui/navigate.js) brings this page back.
document.addEventListener('page-load', start);
start();
