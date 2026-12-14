/**
 * Managing message flags.
 *
 * @author     Michael Slusarz <slusarz@horde.org>
 * @copyright  2014-2015 Horde LLC
 * @license    GPL-2 (http://www.horde.org/licenses/gpl)
 */

var ImpFlagPrefs = {

    // Variables set by other code: confirm_delete, new_prompt

    addFlag: function()
    {
        var category = window.prompt(this.new_prompt, '');
        if (category) {
            this._sendData('add', category);
        }
    },

    _sendData: function(a, d)
    {
        document.getElementById('flag_action').value = a;
        document.getElementById('flag_data').value = d;
        document.getElementById('prefs').submit();
    },

    changeHandler: function(e, elt)
    {
        var elt2;

        if (elt.classList.contains('flagcolorpicker')) {
            elt2 = elt.previousElementSibling;
            if (elt2) {
                elt2.value = elt.value;
                elt2.style.background = elt.value;
                if (e.type === 'change') {
                    elt2.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        } else if (elt.id.startsWith('bg_')) {
            elt.style.background = elt.value;
            if (elt.nextElementSibling && elt.nextElementSibling.classList.contains('flagcolorpicker') && /^#[0-9a-f]{6}$/i.test(elt.value)) {
                elt.nextElementSibling.value = elt.value;
            }
        }
    },

    clickHandler: function(e)
    {
        var cnames,
            elt = e.detail.target;

        if (elt.id == 'new_button') {
            this.addFlag();
        } else {
            cnames = elt.className.split(/\s+/);

            if (cnames.indexOf('flagdelete') !== -1) {
                if (window.confirm(this.confirm_delete)) {
                    this._sendData('delete', elt.previousElementSibling.id);
                }
                e.detail.preventDefault();
                e.detail.stopPropagation();
            }
        }
    },

    resetHandler: function()
    {
        document.getElementById('prefs').querySelectorAll('input[type="text"]').forEach(function(i) {
            if (i.id.startsWith('color_')) {
                i.style.backgroundColor = i.value;
            }
        });
    },

    onDomLoad: function()
    {
        HordeCore.initHandler('click');
        document.getElementById('prefs').addEventListener('reset', function() {
            setTimeout(this.resetHandler.bind(this), 100);
        }.bind(this));
    }

};

document.addEventListener('DOMContentLoaded', ImpFlagPrefs.onDomLoad.bind(ImpFlagPrefs));
document.addEventListener('HordeCore:click', ImpFlagPrefs.clickHandler.bind(ImpFlagPrefs));
document.addEventListener('change', function(e) {
    if (e.target.matches('INPUT')) {
        ImpFlagPrefs.changeHandler(e, e.target);
    }
});
document.addEventListener('input', function(e) {
    if (e.target.matches('INPUT.flagcolorpicker')) {
        ImpFlagPrefs.changeHandler(e, e.target);
    }
});
