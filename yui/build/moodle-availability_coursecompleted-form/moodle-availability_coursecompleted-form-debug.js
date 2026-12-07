YUI.add('moodle-availability_coursecompleted-form', function (Y, NAME) {

/**
 * JavaScript for form editing course completed condition.
 *
 * @module moodle-availability_coursecompleted-form
 */
M.availability_coursecompleted = M.availability_coursecompleted || {};

// Class M.availability_coursecompleted.form @extends M.core_availability.plugin.
M.availability_coursecompleted.form = Y.Object(M.core_availability.plugin);

// Options available for selection.
M.availability_coursecompleted.form.completed = null;

/**
 * Initialises this plugin.
 *
 * @method initInner
 * @param {Array} courses Array of objects containing courseid => shortname
 */
M.availability_coursecompleted.form.initInner = function(courses) {
    this.courses = courses;
};

M.availability_coursecompleted.form.getNode = function(json) {
    // Create HTML structure.
    var uniqueid = Y.guid().replace(/[^a-zA-Z0-9]/g, '');
    var selectid = 'courses' + uniqueid;
    var tit = M.util.get_string('title', 'availability_coursecompleted');
    var html = '<label class="mb-3"><span class="p-r-1">' + tit + '</span>';
    html += '<span class="availability-coursecompleted"><select class="form-select" name="id" title="' + tit + '">';
    html += '<option value="1">' + M.util.get_string('yes', 'moodle') + '</option>';
    html += '<option value="0">' + M.util.get_string('no', 'moodle') + '</option>';
    html += '</select></span></label><br/>';
    var tut = M.util.get_string('select', 'availability_coursecompleted');
    html += '<div class="mb-3 w-100"><label class="p-r-1" for="' + selectid + '">' + tut + '</label>';
    html += '<select class="form-select" id="' + selectid + '" name="courses">';
    for (var i = 0; i < this.courses.length; i++) {
        var course = this.courses[i];
        // String has already been escaped using format_string.
        html += '<option value="' + course.id + '">' + course.name + '</option>';
    }
    html += '</select></div>';
    var node = Y.Node.create('<span class="d-flex flex-wrap align-items-center">' + html + '</span>');

    // Set initial values (leave default 'choose' if creating afresh).
    var courseid = '0';
    if (json.creating === undefined) {
        if (json.id !== undefined) {
            node.one('select[name=id]').set('value', '' + json.id);
        } else if (json.id === undefined) {
            node.one('select[name=id]').set('value', 0);
        }
        if (json.courseid !== undefined) {
            courseid = '' + json.courseid;
        }
    }
    node.one('select[name=courses]').set('value', courseid);

    // The node must be attached to the page before the autocomplete can be created.
    var enhance = function() {
        if (!node.inDoc()) {
            Y.later(50, null, enhance);
            return;
        }
        require(['core/form-autocomplete'], function(autocomplete) {
            // The default 'noselection' and 'nosuggestions' strings of the autocomplete are used.
            autocomplete.enhance('#' + selectid, false, '', M.util.get_string('select', 'availability_coursecompleted'))
                .then(function() {
                    // The core adds an empty option to a single select so that it can be deselected. Deselecting is done
                    // with the X of the selection, so this option is excluded from the suggestions.
                    node.getDOMNode().querySelectorAll('select[name=courses] option:not([value])').forEach(function(option) {
                        option.setAttribute('data-enabled', 'disabled');
                    });
                    return true;
                });
        });
    };
    enhance();

    // Add event handlers (first time only).
    if (!M.availability_coursecompleted.form.addedEvents) {
        M.availability_coursecompleted.form.addedEvents = true;
        var root = Y.one('.availability-field');
        root.delegate('change', function() {
            // Just update the form fields.
            M.core_availability.form.update();
        }, '.availability_coursecompleted select');
    }

    return node;
};

M.availability_coursecompleted.form.fillValue = function(value, node) {
    value.id = parseInt(node.one('select[name=id]').get('value'));
    // No selection means the current course.
    value.courseid = parseInt(node.one('select[name=courses]').get('value')) || 0;
};


}, '@VERSION@', {"requires": ["base", "node", "event", "moodle-core_availability-form"]});
