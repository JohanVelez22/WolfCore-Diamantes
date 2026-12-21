<?php

/*
|--------------------------------------------------------------------------
| Helpers globales para las vistas migradas de CodeIgniter
|--------------------------------------------------------------------------
| Mismos nombres y misma salida que en CodeIgniter 3.1.13 (url_helper, form_helper, MY_form_helper y
| vista_helper de WolfCore), para que una vista migrada produzca el mismo HTML. Las funciones de formulario
| son copia de CodeIgniter (licencia MIT, © British Columbia Institute of Technology) con el escapado del
| texto de las opciones de MY_form_helper (V-19).
*/

use App\Support\Permisos;
use App\Support\Vista;

if (! function_exists('base_url')) {
    function base_url(string $ruta = ''): string
    {
        return Vista::url($ruta);
    }
}

if (! function_exists('csp_nonce')) {
    function csp_nonce(): string
    {
        return Vista::nonce();
    }
}

if (! function_exists('csp_script')) {
    function csp_script(string $codigo): string
    {
        return '<script nonce="'.Vista::nonce().'">'.$codigo.'</script>';
    }
}

if (! function_exists('js_texto')) {
    function js_texto(mixed $valor): string
    {
        return Vista::jsTexto($valor);
    }
}

if (! function_exists('html_escape')) {
    function html_escape(mixed $valor): string
    {
        return Vista::e($valor);
    }
}

if (! function_exists('_parse_form_attributes')) {
    /**
     * @param  array<string, mixed>|string  $attributes
     * @param  array<string, mixed>  $default
     */
    function _parse_form_attributes(array|string $attributes, array $default): string
    {
        if (is_array($attributes)) {
            foreach ($default as $key => $val) {
                if (isset($attributes[$key])) {
                    $default[$key] = $attributes[$key];
                    unset($attributes[$key]);
                }
            }
            if (count($attributes) > 0) {
                $default = array_merge($default, $attributes);
            }
        }
        $att = '';
        foreach ($default as $key => $val) {
            if ($key === 'value') {
                $val = html_escape($val);
            } elseif ($key === 'name' && ! strlen((string) $default['name'])) {
                continue;
            }
            $att .= $key.'="'.$val.'" ';
        }

        return $att;
    }
}

if (! function_exists('_attributes_to_string')) {
    function _attributes_to_string(mixed $attributes): string
    {
        if (empty($attributes)) {
            return '';
        }
        if (is_object($attributes)) {
            $attributes = (array) $attributes;
        }
        if (is_array($attributes)) {
            $atts = '';
            foreach ($attributes as $key => $val) {
                $atts .= ' '.$key.'="'.$val.'"';
            }

            return $atts;
        }

        return is_string($attributes) ? ' '.$attributes : '';
    }
}

if (! function_exists('csrf_nombre')) {
    /** get_csrf_token_name() */
    function csrf_nombre(): string
    {
        return (string) config('wolfcore.csrf.campo');
    }
}

if (! function_exists('csrf_hash')) {
    /** get_csrf_hash(): el token de esta petición (lo fija el middleware CsrfCodeIgniter) */
    function csrf_hash(): string
    {
        return (string) request()->attributes->get('csrf_hash', '');
    }
}

if (! function_exists('form_open')) {
    /**
     * form_open() de CodeIgniter: agrega el campo CSRF (con el "ruido" de espacios contra BREACH) en los
     * formularios POST a la propia aplicación.
     *
     * @param  array<string, mixed>|string  $attributes
     * @param  array<string, mixed>|string  $hidden
     */
    function form_open(string $action = '', array|string $attributes = [], array|string $hidden = []): string
    {
        if (! $action) {
            $action = base_url(request()->path() === '/' ? '' : request()->path());
        } elseif (! str_contains($action, '://')) {
            $action = base_url($action);
        }
        $attributes = _attributes_to_string($attributes);
        if (stripos($attributes, 'method=') === false) {
            $attributes .= ' method="post"';
        }
        if (stripos($attributes, 'accept-charset=') === false) {
            $attributes .= ' accept-charset="utf-8"';
        }
        $form = '<form action="'.$action.'"'.$attributes.">\n";
        if (is_array($hidden)) {
            foreach ($hidden as $name => $value) {
                $form .= '<input type="hidden" name="'.$name.'" value="'.html_escape($value).'" />'."\n";
            }
        }
        if (str_contains($action, (string) config('wolfcore.url_base')) && ! stripos($form, 'method="get"')) {
            [, $ruido] = unpack('c', random_bytes(1));
            $antes = $ruido < 0 ? str_repeat(' ', abs($ruido)) : '';
            $despues = $ruido > 0 ? str_repeat(' ', $ruido) : '';
            $form .= sprintf('%s<input type="hidden" name="%s" value="%s" />%s%s', $antes, csrf_nombre(), csrf_hash(), $despues, "\n");
        }

        return $form;
    }
}

if (! function_exists('form_open_multipart')) {
    /**
     * form_open_multipart() de CodeIgniter: form_open() con enctype multipart/form-data.
     *
     * @param  array<string, mixed>|string  $attributes
     * @param  array<string, mixed>|string  $hidden
     */
    function form_open_multipart(string $action = '', array|string $attributes = [], array|string $hidden = []): string
    {
        if (is_string($attributes)) {
            $attributes .= ' enctype="multipart/form-data"';
        } else {
            $attributes['enctype'] = 'multipart/form-data';
        }

        return form_open($action, $attributes, $hidden);
    }
}

if (! function_exists('form_close')) {
    function form_close(string $extra = ''): string
    {
        return '</form>'.$extra;
    }
}

if (! function_exists('form_input')) {
    /**
     * @param  array<string, mixed>|string  $data
     */
    function form_input(array|string $data = '', string $value = '', mixed $extra = ''): string
    {
        $defaults = [
            'type' => 'text',
            'name' => is_array($data) ? '' : $data,
            'value' => $value,
        ];

        return '<input '._parse_form_attributes($data, $defaults)._attributes_to_string($extra)." />\n";
    }
}

if (! function_exists('form_textarea')) {
    /**
     * form_textarea() de CodeIgniter 3.1.13.
     *
     * @param  array<string, mixed>|string  $data
     */
    function form_textarea(array|string $data = '', string $value = '', mixed $extra = ''): string
    {
        $defaults = [
            'name' => is_array($data) ? '' : $data,
            'cols' => '40',
            'rows' => '10',
        ];
        if (! is_array($data) || ! isset($data['value'])) {
            $valor = $value;
        } else {
            $valor = $data['value'];
            unset($data['value']);
        }

        return '<textarea '._parse_form_attributes($data, $defaults)._attributes_to_string($extra).'>'.html_escape($valor)."</textarea>\n";
    }
}

if (! function_exists('form_dropdown')) {
    /**
     * @param  array<string, mixed>|string  $data
     * @param  array<int|string, mixed>|mixed  $options
     * @param  array<int, mixed>|mixed  $selected
     */
    function form_dropdown(array|string $data = '', mixed $options = [], mixed $selected = [], mixed $extra = ''): string
    {
        $defaults = [];
        if (is_array($data)) {
            if (isset($data['selected'])) {
                $selected = $data['selected'];
                unset($data['selected']);
            }
            if (isset($data['options'])) {
                $options = $data['options'];
                unset($data['options']);
            }
        } else {
            $defaults = ['name' => $data];
        }
        is_array($selected) or $selected = [$selected];
        is_array($options) or $options = [$options];
        if (empty($selected)) {
            $post = request()->request;
            if (is_array($data)) {
                if (isset($data['name']) && $post->has($data['name'])) {
                    $selected = [$post->get($data['name'])];
                }
            } elseif ($post->has($data)) {
                $selected = [$post->get($data)];
            }
        }
        $extra = _attributes_to_string($extra);
        $multiple = (count($selected) > 1 && stripos($extra, 'multiple') === false) ? ' multiple="multiple"' : '';
        $form = '<select '.rtrim(_parse_form_attributes($data, $defaults)).$extra.$multiple.">\n";
        foreach ($options as $key => $val) {
            $key = (string) $key;
            if (is_array($val)) {
                if (empty($val)) {
                    continue;
                }
                $form .= '<optgroup label="'.html_escape($key)."\">\n";
                foreach ($val as $optgroup_key => $optgroup_val) {
                    $sel = in_array($optgroup_key, $selected) ? ' selected="selected"' : '';
                    $form .= '<option value="'.html_escape($optgroup_key).'"'.$sel.'>'
                        .html_escape((string) $optgroup_val)."</option>\n";
                }
                $form .= "</optgroup>\n";
            } else {
                $form .= '<option value="'.html_escape($key).'"'
                    .(in_array($key, $selected) ? ' selected="selected"' : '').'>'
                    .html_escape((string) $val)."</option>\n";
            }
        }

        return $form."</select>\n";
    }
}

if (! function_exists('tiene_permiso')) {
    /** Verificar::tienePermiso() para las vistas: posición de la cadena de control o nombre de config/funciones.php */
    function tiene_permiso(int|string $permiso): bool
    {
        return app(Permisos::class)->tiene($permiso);
    }
}

// Helpers de vista de cada módulo (equivalentes de helpers de CodeIgniter): un archivo por módulo en app/helpers/,
// cada función envuelta en function_exists.
foreach (glob(__DIR__.'/helpers/*.php') ?: [] as $archivoHelper) {
    require_once $archivoHelper;
}
