Ext.define('Tualo.ReportExport.AccountingExport', {
    extend: 'Ext.tab.Panel',
    title: 'Buchhaltungsexport',
    iconCls: 'fa fa-file-export',

    initComponent: function () {
        this.items = [{
            xtype: 'grid',
            itemId: 'positions',
            title: 'Rechnungsausgang',
            disabled: true,
            store: { fields: ['id', 'beleg', 'pos', 'periode', 'konto'] },
            selModel: { selType: 'checkboxmodel' },
            columns: [
                { text: 'Beleg', dataIndex: 'beleg', flex: 1 },
                { text: 'Position', dataIndex: 'pos', flex: 1 },
                { text: 'Positions-ID', dataIndex: 'id', flex: 1 },
                { text: 'Buchungsperiode', dataIndex: 'periode', flex: 1 },
                { text: 'Konto', dataIndex: 'konto', flex: 1 }
            ],
            tbar: [{
                xtype: 'textfield',
                itemId: 'period',
                fieldLabel: 'Buchungsperiode',
                emptyText: 'JJJJ-MM (optional)',
                maxLength: 7,
                width: 270
            }, {
                text: 'Filtern / Neu laden',
                handler: () => this.loadPositions(0, this.down('#period').getValue().trim())
            }, '->', {
                text: 'Ausgewählte Belege exportieren',
                handler: () => this.exportInvoices()
            }],
            bbar: [{
                itemId: 'previous',
                text: 'Zurück',
                disabled: true,
                handler: () => this.loadPositions(this.start - this.pageSize, this.period)
            }, {
                itemId: 'pageInfo',
                xtype: 'tbtext',
                text: ''
            }, {
                itemId: 'next',
                text: 'Weiter',
                disabled: true,
                handler: () => this.loadPositions(this.start + this.pageSize, this.period)
            }, '->', {
                xtype: 'tbtext',
                text: 'Eine ausgewählte Position exportiert den vollständigen Beleg.'
            }]
        }, {
            xtype: 'grid',
            itemId: 'history',
            title: 'Exporthistorie',
            store: { fields: ['id', 'erstellt_am', 'periode', 'dateiname', 'zeilen', 'positionen'] },
            columns: [
                { text: 'Export-Nr.', dataIndex: 'id' },
                {
                    text: 'Datei / Markierung', dataIndex: 'dateiname', flex: 2,
                    renderer: (name, meta, record) => Ext.String.htmlEncode(name)
                        + (Number(record.get('zeilen')) === 0 ? ' (kein Download)' : '')
                },
                { text: 'Erstellt am', dataIndex: 'erstellt_am', flex: 1 },
                { text: 'Buchungsperiode', dataIndex: 'periode', flex: 1 },
                { text: 'Zeilen', dataIndex: 'zeilen' },
                { text: 'Positionen', dataIndex: 'positionen' }
            ],
            listeners: {
                itemdblclick: (view, record) => this.downloadHistory(record)
            },
            tbar: [{
                text: 'Neu laden',
                handler: () => this.loadHistory()
            }, {
                text: 'Datei herunterladen',
                handler: () => {
                    const record = this.down('#history').getSelectionModel().getSelection()[0];
                    this.downloadHistory(record);
                }
            }, {
                text: 'Kontenbericht (PDF)',
                handler: () => {
                    const record = this.down('#history').getSelectionModel().getSelection()[0];
                    if (!record || Number(record.get('zeilen')) === 0 || Number(record.get('positionen')) === 0) {
                        Ext.Msg.alert('Buchhaltungsexport', 'Bitte einen Rechnungsexport mit Datei auswählen.');
                        return;
                    }
                    window.location.assign('./report-export/summary/' + encodeURIComponent(record.get('id')));
                }
            }]
        }, {
            xtype: 'panel',
            itemId: 'customers',
            title: 'Kundenstammdaten',
            disabled: true,
            bodyPadding: 20,
            html: 'Exportiert alle Kundenstammdaten des DS-Datensatzes ohne Buchungsperiode.',
            tbar: [{
                text: 'Kundenstammdaten exportieren',
                handler: (button) => this.runExport(button.up('panel'), 'customers', {})
            }]
        }];
        this.activeTab = 1;
        this.callParent();
        this.on('afterrender', () => this.loadHistory(true), this, { single: true });
    },

    pageSize: 100,
    start: 0,
    period: '',

    request: function (panel, path, method, params, onSuccess) {
        panel.setLoading('Bitte warten ...');
        Ext.Ajax.request({
            url: './report-export/' + path,
            method: method,
            params: params,
            timeout: 300000,
            callback: (options, success, response) => {
                if (panel.destroyed) return;
                panel.setLoading(false);
                const result = Ext.decode(response.responseText, true);
                if (success && result && result.success === true) {
                    onSuccess(result);
                } else {
                    Ext.Msg.alert('Buchhaltungsexport', Ext.String.htmlEncode(
                        (result && result.msg) || 'Die Anfrage konnte nicht abgeschlossen werden.'
                    ));
                }
            }
        });
    },

    loadPositions: function (start, period) {
        const grid = this.down('#positions');
        this.request(grid, 'positions', 'GET', { start: start, period: period }, (result) => {
            if (start > 0 && result.rows.length === 0) {
                this.loadPositions(0, period);
                return;
            }
            this.start = start;
            this.period = period;
            grid.getSelectionModel().deselectAll();
            grid.getStore().loadData(result.rows);
            this.down('#previous').setDisabled(start === 0);
            this.down('#next').setDisabled(!result.more);
            this.down('#pageInfo').setText('Seite ' + (start / this.pageSize + 1));
        });
    },

    loadHistory: function (initial) {
        const grid = this.down('#history');
        this.request(grid, 'history', 'GET', {}, (result) => {
            grid.getStore().loadData(result.rows);
            this.down('#positions').setDisabled(!result.invoices);
            this.down('#customers').setDisabled(!result.customers);
            if (initial && result.invoices) {
                this.setActiveTab(this.down('#positions'));
                this.loadPositions(0, '');
            } else if (initial && result.customers) {
                this.setActiveTab(this.down('#customers'));
            }
        });
    },

    exportInvoices: function () {
        const grid = this.down('#positions');
        const ids = grid.getSelectionModel().getSelection().map(record => String(record.get('id')));
        if (!ids.length) {
            Ext.Msg.alert('Buchhaltungsexport', 'Bitte mindestens eine noch nicht exportierte Position auswählen.');
        } else if (this.down('#period').getValue().trim() !== this.period) {
            Ext.Msg.alert('Buchhaltungsexport', 'Bitte die geänderte Buchungsperiode zuerst anwenden.');
        } else {
            this.runExport(grid, 'invoices', { positions: Ext.encode(ids), period: this.period });
        }
    },

    runExport: function (panel, path, params) {
        this.request(panel, path, 'POST', params, (result) => {
            this.download(result.id);
            this.loadHistory(false);
            if (path === 'invoices') this.loadPositions(this.start, this.period);
        });
    },

    downloadHistory: function (record) {
        if (!record) {
            Ext.Msg.alert('Buchhaltungsexport', 'Bitte eine Datei auswählen.');
        } else if (Number(record.get('zeilen')) === 0) {
            Ext.Msg.alert('Buchhaltungsexport', 'Für diese Altbestandsmarkierung gibt es keine Exportdatei.');
        } else {
            this.download(record.get('id'));
        }
    },

    download: function (id) {
        window.location.assign('./report-export/download/' + encodeURIComponent(id));
    }
});

Ext.define('Tualo.routes.reportExport.AccountingExport', {
    statics: {
        load: async function () {
            return [{ name: 'Buchhaltungsexport', path: '#report-export' }];
        }
    },
    url: 'report-export',
    handler: {
        action: function () {
            Ext.getApplication().addView('Tualo.ReportExport.AccountingExport');
        },
        before: function (action) {
            action.resume();
        }
    }
});
