<?php

namespace App\Models\Legacy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class FormField extends Model
{
    public static $typeStrings = [
        Form::class => 'form',
        Field::class => 'field',
        Decision::class => 'decision',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'form_id',
        'field_id',
        'fieldable_type',
        'field_order',
    ];

    public static function formFields($form_id)
    {
        return FormField::where('form_id', $form_id)->orderBy('field_order', 'asc')->get();
    }
    /*
        public static function formFieldsWithAnswers($job_id, $form_id){
            $results = [];
            foreach(FormField::formFields($form_id) as $formfield){
                switch($formfield->fieldable_type){
                    case Field::class:
                        $results[$formfield] = Answer::fieldAnswer($job_id, $formfield->fieldable_id);
                        break;
                    case Form::class:
                        $results[$formfield] = FormField::formFieldsWithAnswers($job_id, $formfield->fieldable_id);
                        break;
                }
            }

            return $results;
        }*/

    public static function fromRelation($form_id, $formfield_type, $fieldable_id)
    {
        return FormField::where('form_id', $form_id)->where('fieldable_type', $formfield_type)->where('fieldable_id', $fieldable_id)->first();
    }

    public static function sortedList($form_id)
    {
        $fields = [];
        $form_fields = FormField::where('form_id', $form_id)->orderBy('field_order', 'asc')->get();
        foreach ($form_fields as $form_field) {
            if ($form_field->fieldable_type == Form::class) {
                $fields[] = Form::find($form_field->field_id);
            } elseif ($form_field->fieldable_type == Field::class) {
                $fields[] = Field::find($form_field->field_id);
            } else {

            }
        }

        return $fields;
    }

    /*  public function subforms()
      {
          return FormField::where('form_id',$this->id)->where('fieldable_type', Form::class)->where('');
          DB::table('form_fields')
              ->join('forms', 'forms.id', '=', 'form_fields.fieldable_id')
              ->where('form_field.fieldable_type', Form::class)
              ->pluck('forms.id')
              ->toArray();
      }*/

    public static function allFieldList($form_id)
    {
        return FormField::where('form_id', $form_id)->where('fieldable_type', Field::class)->orderBy('field_order', 'asc')->pluck('fieldable_id')->toArray();
    }

    // Returns all Fields not already used by this form
    public static function unusedFieldList($form_id)
    {
        return Field::where('company_id', config('company.id'))->whereNotIn('id', FormField::allFieldList($form_id))->get();
    }

    public static function allFormList($form_id)
    {
        return FormField::where('form_id', $form_id)->where('fieldable_type', Form::class)->orderBy('field_order', 'asc')->pluck('fieldable_id')->toArray();
    }

    // Returns all Forms not already used by this form
    public static function unusedFormList($form_id)
    {
        return Form::where('company_id', config('company.id'))->whereNotIn('id', FormField::allFormList($form_id))->get();
    }

    public static function lastOrder(int $form_id)
    {
        $order = FormField::where('form_id', $form_id)->orderBy('field_order', 'desc')->pluck('field_order')->first();
        if ($order) {
            return $order;
        } else {
            return 0;
        }
    }

    public static function orderDown(int $form_id, int $down_formfield_id, int $before_formfield_id = 0): int
    {
        if (! $down_formfield_id) {
            $last_formfield = FormField::where('form_id', $form_id)->orderBy('field_order', 'desc')->first();
            if (empty($last_formfield)) {
                return 1;
            } else {
                $order = $last_formfield->field_order + 1;
            }
        } else {
            $down_formfield = FormField::find($down_formfield_id);
            if (empty($down_formfield)) {
                return 1;
            }
            $order = $down_formfield->field_order;
        }

        if (! $before_formfield_id) {
            $formfields = FormField::where('form_id', $form_id)->where('field_order', '>=', $order)->orderBy('field_order', 'asc')->get();
            foreach ($formfields as $formfield) {
                if ($formfield->id == $before_formfield_id) {
                    return $order;
                }
                $formfield->field_order++;
                $formfield->save();
            }
        } else {
            $before_formfield = FormField::findOrFail($before_formfield_id);
            if ($before_formfield->field_order > $order) {
                $formfields = FormField::where('form_id', $form_id)->where('field_order', '>=', $order)->orderBy('field_order', 'asc')->get();
                foreach ($formfields as $formfield) {
                    if ($formfield->id == $before_formfield_id) {
                        return $order;
                    }
                    $formfield->field_order++;
                    $formfield->save();
                }
            } else {
                $formfields = FormField::where('form_id', $form_id)->where('field_order', '<', $order)->orderBy('field_order', 'desc')->get();
                foreach ($formfields as $formfield) {
                    if ($formfield->id == $before_formfield_id) {
                        return $order - 1;
                    }
                    $formfield->field_order--;
                    $formfield->save();
                }

            }
        }

        return $order;
    }

    public static function orderRemove(int $form_id, int $order)
    {
        $formfields = FormField::where('form_id', $form_id)->where('field_order', '>', $order)->orderBy('field_order', 'asc')->get();
        foreach ($formfields as $formfield) {
            $formfield->field_order--;
            $formfield->save();
        }
    }

    public function field()
    {
        return $this->belongsTo(Field::class, 'fieldable_id');
    }

    public function form()
    {
        return $this->belongsTo(Form::class, 'fieldable_id');
    }

    public function decision()
    {
        return $this->belongsTo(Decision::class, 'fieldable_id');
    }
}
