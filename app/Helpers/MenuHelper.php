<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Auth;

class MenuHelper
{
    public static function getMenuGroups()
    {
        $user = Auth::user();
        $role = $user ? $user->role : '';
        
        $menus = [];
        
        // Utama
        $mainGroup = [
            'group' => 'MENU UTAMA',
            'items' => [
                ['name' => 'Dashboard', 'path' => route('dashboard', [], false), 'icon' => 'dashboard'],
                ['name' => 'WhatsApp', 'path' => route('whatsapp', [], false), 'icon' => 'chat'],
            ],
        ];
        
        // Analisis & Monitoring
        if (in_array($role, ['admin_provinsi', 'koordinator_provinsi', 'admin_kabkota', 'koordinator_kabkota'])) {
            $mainGroup['items'][] = ['name' => 'Analisis Lanjutan', 'path' => route('analisis', [], false), 'icon' => 'charts'];
            $mainGroup['items'][] = ['name' => 'Monitoring', 'path' => route('monitoring', [], false), 'icon' => 'dashboard'];
        }
        
        // Tools AI
        $toolsGroup = [
            'group' => 'TOOLS',
            'items' => [
                ['name' => 'Bot Chat AI', 'path' => route('bot-chat', [], false), 'icon' => 'support-ticket'],
            ],
        ];
        if (in_array($role, ['admin_provinsi', 'admin_kabkota', 'petugas'])) {
            $toolsGroup['items'][] = ['name' => 'Text-to-Speech', 'path' => route('tts', [], false), 'icon' => 'support-ticket'];
        }
        
        // Sistem
        $sysGroup = [
            'group' => 'SISTEM',
            'items' => [],
        ];
        // if (in_array($role, ['admin_provinsi', 'koordinator_provinsi', 'admin_kabkota', 'koordinator_kabkota'])) {
        //     $sysGroup['items'][] = ['name' => 'Hak Akses', 'path' => route('roles', [], false), 'icon' => 'authentication'];
        // }
        
        if (in_array($role, ['admin_provinsi'])) {
            $sysGroup['items'][] = ['name' => 'Pengaturan AI', 'path' => route('ai-settings', [], false), 'icon' => 'tables'];
        }
        
        if (in_array($role, ['admin_provinsi', 'admin_kabkota'])) {
            $sysGroup['items'][] = ['name' => 'Manajemen User', 'path' => route('users', [], false), 'icon' => 'user-profile'];
        }
        
        $menus[] = $mainGroup;
        if (!empty($toolsGroup['items'])) $menus[] = $toolsGroup;
        if (!empty($sysGroup['items'])) $menus[] = $sysGroup;
        
        return $menus;
    }

    public static function getIconSvg($iconName)
    {
        // Re-use icons from original TailAdmin Helper or fallback
        $icons = [
            'dashboard' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C10.8954 2 10 2.89543 10 4V10C10 11.1046 10.8954 12 12 12H18C19.1046 12 20 11.1046 20 10V4C20 2.89543 19.1046 2 18 2H12ZM12 3.5H18C18.2761 3.5 18.5 3.72386 18.5 4V10C18.5 10.2761 18.2761 10.5 18 10.5H12C11.7239 10.5 11.5 10.2761 11.5 10V4C11.5 3.72386 11.7239 3.5 12 3.5Z" fill="currentColor"/><path fill-rule="evenodd" clip-rule="evenodd" d="M4 14C4 12.8954 4.89543 12 6 12H12C13.1046 12 14 12.8954 14 14V20C14 21.1046 13.1046 22 12 22H6C4.89543 22 4 21.1046 4 20V14ZM6 13.5H12C12.2761 13.5 12.5 13.7239 12.5 14V20C12.5 20.2761 12.2761 20.5 12 20.5H6C5.72386 20.5 5.5 20.2761 5.5 20V14C5.5 13.7239 5.72386 13.5 6 13.5Z" fill="currentColor"/><path fill-rule="evenodd" clip-rule="evenodd" d="M4 4C4 2.89543 4.89543 2 6 2H8C9.10457 2 10 2.89543 10 4V8C10 9.10457 9.10457 10 8 10H6C4.89543 10 4 9.10457 4 8V4ZM6 3.5H8C8.27614 3.5 8.5 3.72386 8.5 4V8C8.5 8.27614 8.27614 8.5 8 8.5H6C5.72386 8.5 5.5 8.27614 5.5 8V4C5.5 3.72386 5.72386 3.5 6 3.5Z" fill="currentColor"/><path fill-rule="evenodd" clip-rule="evenodd" d="M16 14C16 12.8954 16.8954 12 18 12H20C21.1046 12 22 12.8954 22 14V18C22 19.1046 21.1046 20 20 20H18C16.8954 20 16 19.1046 16 18V14ZM18 13.5H20C20.2761 13.5 20.5 13.7239 20.5 14V18C20.5 18.2761 20.2761 18.5 20 18.5H18C17.7239 18.5 17.5 18.2761 17.5 18V14C17.5 13.7239 17.7239 13.5 18 13.5Z" fill="currentColor"/></svg>',
            'chat' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M4.00002 12.0957C4.00002 7.67742 7.58174 4.0957 12 4.0957C16.4183 4.0957 20 7.67742 20 12.0957C20 16.514 16.4183 20.0957 12 20.0957H5.06068L6.34317 18.8132C6.48382 18.6726 6.56284 18.4818 6.56284 18.2829C6.56284 18.084 6.48382 17.8932 6.34317 17.7526C4.89463 16.304 4.00002 14.305 4.00002 12.0957ZM12 2.5957C6.75332 2.5957 2.50002 6.849 2.50002 12.0957C2.50002 14.4488 3.35633 16.603 4.77303 18.262L2.71969 20.3154C2.50519 20.5299 2.44103 20.8525 2.55711 21.1327C2.6732 21.413 2.94668 21.5957 3.25002 21.5957H12C17.2467 21.5957 21.5 17.3424 21.5 12.0957C21.5 6.849 17.2467 2.5957 12 2.5957Z" fill="currentColor"/></svg>',
            'charts' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 19V5C4 4.44772 4.44772 4 5 4H19" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M8 15L12 11L16 15M16 15L20 11" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'support-ticket' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M20 17.0518V12C20 7.58174 16.4183 4 12 4C7.58168 4 3.99994 7.58174 3.99994 12V17.0518M19.9998 14.041V19.75C19.9998 20.5784 19.3282 21.25 18.4998 21.25H13.9998M6.5 18.75H5.5C4.67157 18.75 4 18.0784 4 17.25V13.75C4 12.9216 4.67157 12.25 5.5 12.25H6.5C7.32843 12.25 8 12.9216 8 13.75V17.25C8 18.0784 7.32843 18.75 6.5 18.75Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'authentication' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M14 2.75C14 2.33579 14.3358 2 14.75 2C15.1642 2 15.5 2.33579 15.5 2.75V5.73291L17.75 5.73291H19C19.4142 5.73291 19.75 6.0687 19.75 6.48291C19.75 6.89712 19.4142 7.23291 19 7.23291H18.5L18.5 12.2329C18.5 15.5691 15.9866 18.3183 12.75 18.6901V21.25C12.75 21.6642 12.4142 22 12 22C11.5858 22 11.25 21.6642 11.25 21.25V18.6901C8.01342 18.3183 5.5 15.5691 5.5 12.2329L5.5 7.23291H5C4.58579 7.23291 4.25 6.89712 4.25 6.48291C4.25 6.0687 4.58579 5.73291 5 5.73291L6.25 5.73291L8.5 5.73291L8.5 2.75C8.5 2.33579 8.83579 2 9.25 2C9.66421 2 10 2.33579 10 2.75L10 5.73291L14 5.73291V2.75Z" fill="currentColor"/></svg>',
            'tables' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4 6H20M4 12H20M4 18H20" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
            'user-profile' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 11C14.2091 11 16 9.20914 16 7C16 4.79086 14.2091 3 12 3C9.79086 3 8 4.79086 8 7C8 9.20914 9.79086 11 12 11Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M6 21V19C6 16.7909 7.79086 15 10 15H14C16.2091 15 18 16.7909 18 19V21" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        ];

        return $icons[$iconName] ?? $icons['dashboard'];
    }
}
