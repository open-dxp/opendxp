opendxp.registerNS("opendxp.bundle.seo.redirectEditor");

/**
 * Edits every field of a redirect, also the ones the grid does not show. The redirects grid opens it for a row, and
 * the HTTP error log opens it to create a redirect for a URL that was not found.
 *
 * @private
 */
opendxp.bundle.seo.redirectEditor = Class.create({

    /**
     * @param {Object} data the redirect, or the values to start a new one with
     * @param {Function} onSave receives the saved redirect
     */
    initialize: function (data, onSave) {
        this.data = data || {};
        this.onSave = onSave || Ext.emptyFn;

        Ext.Ajax.request({
            url: Routing.generate('opendxp_bundle_seo_redirects_statuscodes'),
            success: function (response) {
                this.show(Ext.decode(response.responseText).config.statuscodes);
            }.bind(this)
        });
    },

    show: function (statusCodes) {
        const isNew = !this.data.id;

        this.form = new Ext.form.FormPanel({
            bodyStyle: "padding: 10px;",
            scrollable: "y",
            defaults: {
                xtype: "fieldset",
                defaults: {
                    labelWidth: 170,
                    anchor: "100%"
                }
            },
            items: [
                {
                    title: t("redirect_settings"),
                    items: this.settingsFields()
                },
                {
                    title: t("source"),
                    items: this.sourceFields()
                },
                {
                    title: t("target"),
                    items: this.targetFields(statusCodes)
                },
                {
                    title: t("redirect_usage"),
                    hidden: isNew,
                    cls: "opendxp_redirect_usage",
                    defaults: {
                        xtype: "displayfield",
                        isFormField: false,
                        labelWidth: 170,
                        anchor: "100%",
                        margin: "0 0 4 0"
                    },
                    items: this.usageFields()
                }
            ]
        });

        this.window = new Ext.Window({
            title: isNew ? t("redirect_new") : t("redirect_number").replace("%id%", this.data.id),
            iconCls: "opendxp_icon_redirects",
            width: 720,
            maxHeight: Ext.getBody().getViewSize().height - 40,
            modal: false,
            layout: "fit",
            items: [this.form],
            buttons: [
                {
                    text: t("save"),
                    iconCls: "opendxp_icon_accept",
                    handler: this.save.bind(this)
                }
            ]
        });

        this.window.show();
        this.updateFields();
    },

    settingsFields: function () {
        const data = this.data;

        return [
            {
                xtype: "checkbox",
                name: "active",
                fieldLabel: t("active"),
                value: data.id ? !!data.active : true
            },
            {
                xtype: "checkbox",
                name: "protected",
                fieldLabel: t("redirect_protected"),
                value: !!data.protected,
                hidden: !opendxp.globalmanager.get("user").isAllowed("redirects_protected")
            },
            opendxp.bundle.seo.redirectPriorityCombo({
                name: "priority",
                fieldLabel: t("priority"),
                value: parseInt(data.priority || 1, 10),
                listeners: {
                    change: this.updateFields.bind(this)
                }
            }),
            opendxp.bundle.seo.redirectHint("priorityHint", t("redirect_priority_99_hint")),
            {
                xtype: "fieldcontainer",
                layout: "hbox",
                defaults: {
                    xtype: "datefield",
                    format: "Y-m-d"
                },
                items: [
                    {
                        name: "validFrom",
                        fieldLabel: t("redirect_valid_from"),
                        labelWidth: 170,
                        width: 350,
                        value: opendxp.bundle.seo.redirectDate(data.validFrom)
                    },
                    {
                        name: "expiry",
                        fieldLabel: t("expiry"),
                        labelWidth: 100,
                        flex: 1,
                        margin: "0 0 0 30",
                        value: opendxp.bundle.seo.redirectDate(data.expiry)
                    }
                ]
            }
        ];
    },

    sourceFields: function () {
        const data = this.data;

        return [
            opendxp.bundle.seo.redirectTypeCombo({
                name: "type",
                fieldLabel: t("type"),
                value: data.type || "path",
                listeners: {
                    change: this.updateFields.bind(this)
                }
            }),
            opendxp.bundle.seo.redirectHint("typeHint", ""),
            this.siteCombo("sourceSite", t("source_site")),
            opendxp.bundle.seo.redirectHint("sourceSiteHint", t("redirect_source_site_hint")),
            {
                xtype: "textfield",
                name: "source",
                fieldLabel: t("source"),
                value: data.source || "",
                allowBlank: false
            },
            {
                xtype: "checkbox",
                name: "regex",
                fieldLabel: t("regex"),
                value: !!data.regex
            },
            {
                xtype: "checkbox",
                name: "includeSubdomains",
                fieldLabel: t("redirect_include_subdomains"),
                value: !!data.includeSubdomains
            },
            opendxp.bundle.seo.redirectHint("includeSubdomainsHint", t("redirect_include_subdomains_hint"))
        ];
    },

    targetFields: function (statusCodes) {
        const data = this.data;

        return [
            {
                xtype: "textfield",
                name: "target",
                fieldLabel: t("target"),
                value: data.target || "",
                fieldCls: "input_drop_target",
                listeners: {
                    afterrender: this.acceptDocuments
                }
            },
            this.siteCombo("targetSite", t("target_site")),
            {
                xtype: "combo",
                name: "statusCode",
                fieldLabel: t("status"),
                store: new Ext.data.Store({
                    fields: ["statusCode", "display"],
                    data: statusCodes
                }),
                valueField: "statusCode",
                displayField: "display",
                queryMode: "local",
                editable: false,
                value: parseInt(data.statusCode || 301, 10)
            },
            {
                xtype: "checkbox",
                name: "passThroughParameters",
                fieldLabel: t("pass_through_params"),
                value: !!data.passThroughParameters
            },
            {
                xtype: "checkbox",
                name: "passThroughPath",
                fieldLabel: t("redirect_pass_through_path"),
                value: !!data.passThroughPath
            },
            opendxp.bundle.seo.redirectHint("passThroughPathHint", t("redirect_pass_through_path_hint"))
        ];
    },

    usageFields: function () {
        const data = this.data;
        const dateTime = function (timestamp, fallback) {
            return timestamp ? Ext.Date.format(new Date(timestamp * 1000), "Y-m-d H:i") : fallback;
        };

        return [
            {
                fieldLabel: t("redirect_hits"),
                value: data.hits || 0
            },
            {
                fieldLabel: t("redirect_last_hit"),
                value: dateTime(data.lastHit, t("redirect_never"))
            },
            {
                fieldLabel: t("creationDate"),
                value: dateTime(data.creationDate, "")
            },
            {
                fieldLabel: t("modificationDate"),
                value: dateTime(data.modificationDate, "")
            }
        ];
    },

    siteCombo: function (name, label) {
        return {
            xtype: "combo",
            name: name,
            fieldLabel: label,
            store: opendxp.globalmanager.get("sites"),
            valueField: "id",
            displayField: "domain",
            editable: false,
            queryMode: "local",
            value: this.data[name] || null,
            triggers: {
                clear: {
                    cls: "x-form-clear-trigger",
                    handler: function (field) {
                        field.setValue(null);
                    }
                }
            }
        };
    },

    /**
     * Shows the fields and hints that apply to the type of the redirect.
     */
    updateFields: function () {
        if (!this.form) {
            return;
        }

        const form = this.form.getForm();
        const type = form.findField("type").getValue();
        const isDomain = type === "domain";
        const hint = function (itemId) {
            return this.form.down("#" + itemId);
        }.bind(this);

        hint("typeHint").setValue(t("redirect_type_hint_" + type));
        hint("priorityHint").setHidden(isDomain || form.findField("priority").getValue() !== 99);

        form.findField("regex").setHidden(isDomain);
        form.findField("sourceSite").setHidden(isDomain);
        hint("sourceSiteHint").setHidden(isDomain);
        form.findField("includeSubdomains").setHidden(!isDomain);
        hint("includeSubdomainsHint").setHidden(!isDomain);
        form.findField("passThroughPath").setHidden(!isDomain);
        hint("passThroughPathHint").setHidden(!isDomain);
    },

    acceptDocuments: function (field) {
        new Ext.dd.DropZone(field.getEl(), {
            ddGroup: "element",
            getTargetFromEvent: function () {
                return this.getEl();
            },
            onNodeOver: function (target, dd, e, data) {
                return data.records.length === 1 && in_array(data.records[0].data.type, ["page", "link", "hardlink"])
                    ? Ext.dd.DropZone.prototype.dropAllowed
                    : Ext.dd.DropZone.prototype.dropNotAllowed;
            },
            onNodeDrop: function (target, dd, e, data) {
                if (!opendxp.helpers.dragAndDropValidateSingleItem(data)) {
                    return false;
                }

                field.setValue(data.records[0].data.path);

                return true;
            }
        });
    },

    save: function () {
        const values = this.form.getForm().getFieldValues();
        const timestamp = function (date) {
            return date instanceof Date ? Math.round(date.getTime() / 1000) : null;
        };

        // The form hides the regex checkbox of a domain redirect but still sends its value.
        const redirect = Ext.apply({}, {
            regex: values.type !== "domain" && values.regex,
            validFrom: timestamp(values.validFrom),
            expiry: timestamp(values.expiry),
            sourceSite: values.sourceSite || null,
            targetSite: values.targetSite || null
        }, values);

        if (this.data.id) {
            redirect.id = this.data.id;
        }

        Ext.Ajax.request({
            url: Routing.generate('opendxp_bundle_seo_redirects_redirects', {xaction: this.data.id ? 'update' : 'create'}),
            method: "POST",
            params: {data: Ext.encode(redirect)},
            success: function (response) {
                const answer = Ext.decode(response.responseText);

                if (!answer.success) {
                    const form = this.form.getForm();
                    opendxp.bundle.seo.showRedirectErrors(answer.errors || [], form.findField.bind(form));

                    return;
                }

                this.window.close();
                this.onSave(answer.data, answer.warnings || []);
            }.bind(this)
        });
    }
});

/**
 * The types of a redirect, each with an example of the source it compares.
 */
opendxp.bundle.seo.redirectTypes = function () {
    return [
        ["entire_uri", t('redirects_type_entire_uri') + ': https://host.com/foo?key=value'],
        ["path_query", t('redirects_type_path_query') + ': /foo?key=value'],
        ["path", t('redirects_type_path') + ': /foo'],
        ["domain", t('redirects_type_domain') + ': summer.example.com'],
        ["auto_create", t('auto_create')]
    ];
};

opendxp.bundle.seo.redirectTypeName = function (type) {
    var entry = Ext.Array.findBy(opendxp.bundle.seo.redirectTypes(), function (entry) {
        return entry[0] === type;
    });

    return entry ? entry[1] : type;
};

/**
 * OpenDXP creates redirects of the type auto_create when a document moves. The list offers this type only to a
 * redirect that already has it.
 */
opendxp.bundle.seo.offerRedirectTypes = function (combo, type) {
    var store = combo.getStore();

    store.clearFilter();
    if (type !== 'auto_create') {
        store.filterBy(function (record) {
            return record.get('type') !== 'auto_create';
        });
    }
};

opendxp.bundle.seo.redirectTypeCombo = function (config) {
    var combo = new Ext.form.ComboBox(Ext.merge({
        store: Ext.create('Ext.data.ArrayStore', {
            fields: ['type', 'name'],
            data: opendxp.bundle.seo.redirectTypes()
        }),
        queryMode: "local",
        typeAhead: false,
        editable: false,
        displayField: 'name',
        valueField: 'type',
        listConfig: {minWidth: 350},
        forceSelection: true,
        triggerAction: "all"
    }, config || {}));

    opendxp.bundle.seo.offerRedirectTypes(combo, combo.getValue());

    return combo;
};

opendxp.bundle.seo.redirectPriorityCombo = function (config) {
    return new Ext.form.ComboBox(Ext.merge({
        store: [
            [1, "1 - " + t("lowest")], [2, 2], [3, 3], [4, 4], [5, 5], [6, 6], [7, 7], [8, 8], [9, 9],
            [10, "10 - " + t("highest")],
            [99, "99 - " + t("override_all")]
        ],
        queryMode: "local",
        typeAhead: false,
        editable: false,
        forceSelection: true,
        listConfig: {minWidth: 200},
        triggerAction: "all"
    }, config || {}));
};

opendxp.bundle.seo.redirectDate = function (value) {
    if (value instanceof Date) {
        return value;
    }

    return value ? new Date(parseInt(value, 10) * 1000) : null;
};

/**
 * Marks each field with its error. An error whose field the form does not show is reported in a notification.
 *
 * @param {Array} errors the fields and the translation keys of what is wrong with them
 * @param {Function} findField returns the field of a name
 */
opendxp.bundle.seo.showRedirectErrors = function (errors, findField) {
    const unshown = [];

    errors.forEach(function (error) {
        const field = findField(error.field);
        if (field && field.isVisible()) {
            field.markInvalid(t(error.message));
        } else {
            unshown.push(Ext.util.Format.htmlEncode(t(error.message)));
        }
    });

    if (unshown.length > 0) {
        opendxp.helpers.showNotification(t("error"), unshown.join("<br>"), "error");
    }
};

/**
 * Returns the warnings as translated messages.
 *
 * @param {Array} warnings translation keys with the parameters to fill in
 * @returns {Array}
 */
opendxp.bundle.seo.redirectWarningMessages = function (warnings) {
    return warnings.map(function (warning) {
        let message = t(warning.message);
        Ext.Object.each(warning.parameters || {}, function (key, value) {
            message = message.replace(key, value);
        });

        return message;
    });
};

/**
 * Reports the warnings in a notification, where no redirect row shows them.
 *
 * @param {Array} warnings translation keys with the parameters to fill in
 */
opendxp.bundle.seo.showRedirectWarnings = function (warnings) {
    if (warnings.length === 0) {
        return;
    }

    const messages = opendxp.bundle.seo.redirectWarningMessages(warnings).map(Ext.util.Format.htmlEncode);
    opendxp.helpers.showNotification(t("warning"), messages.join("<br>"), "info");
};

/**
 * Returns the answer of the server to a request, whether it arrives as JSON or as text.
 *
 * @param {Object} response
 * @returns {Object}
 */
opendxp.bundle.seo.redirectAnswer = function (response) {
    if (response && response.responseJson) {
        return response.responseJson;
    }

    try {
        return Ext.decode(response.responseText);
    } catch (e) {
        return {};
    }
};

/**
 * A hint below a field of the redirect window.
 */
opendxp.bundle.seo.redirectHint = function (itemId, text) {
    return {
        xtype: "displayfield",
        isFormField: false,
        itemId: itemId,
        hideLabel: true,
        value: text,
        cls: "opendxp_redirect_hint",
        margin: "-15 0 16 175"
    };
};
