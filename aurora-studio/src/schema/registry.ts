import CodeField from './fields/CodeField.vue'
import SavedField from './fields/SavedField.vue'
import type { Component } from 'vue'
import BorderField from './fields/BorderField.vue'
import ColorField from './fields/ColorField.vue'
import ColumnsField from './fields/ColumnsField.vue'
import DateField from './fields/DateField.vue'
import EditorField from './fields/EditorField.vue'
import IconField from './fields/IconField.vue'
import LengthField from './fields/LengthField.vue'
import LinkField from './fields/LinkField.vue'
import ListLinesField from './fields/ListLinesField.vue'
import MediaField from './fields/MediaField.vue'
import RadioField from './fields/RadioField.vue'
import RangeField from './fields/RangeField.vue'
import RatioField from './fields/RatioField.vue'
import SelectField from './fields/SelectField.vue'
import SelectMultiField from './fields/SelectMultiField.vue'
import ShadowField from './fields/ShadowField.vue'
import SpacingBoxField from './fields/SpacingBoxField.vue'
import TextField from './fields/TextField.vue'
import TextareaField from './fields/TextareaField.vue'
import ToggleField from './fields/ToggleField.vue'
import UploadField from './fields/UploadField.vue'
import UrlField from './fields/UrlField.vue'
import VisibilityField from './fields/VisibilityField.vue'
import VisualRadioField from './fields/VisualRadioField.vue'

export const leafRegistry: Record<string, Component> = {
  'saved': SavedField,
  'text': TextField,
  'textarea': TextareaField,
  'color': ColorField,
  'length': LengthField,
  'url': UrlField,
  'toggle': ToggleField,
  'radio': RadioField,
  'select': SelectField,
  'editor': EditorField,
  'range': RangeField,
  'select-multi': SelectMultiField,
  'columns': ColumnsField,
  'upload': UploadField,
  'icon': IconField,
  'number': RangeField,
  'code': CodeField,
  'classes': TextField,
  'anchor': TextField,
  'border': BorderField,
  'shadow': ShadowField,
  'spacing': SpacingBoxField,
  'ratio': RatioField,
  'list-lines': ListLinesField,
  'link': LinkField,
  'media': MediaField,
  'visual-radio': VisualRadioField,
  'date': DateField,
  'datetime': DateField,
  'visibility': VisibilityField,
}
