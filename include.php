<?php

use Bitrix\Main\Loader;

Loader::includeModule('iblock');

class TrainingLogHandler
{
    public static function OnAfterIBlockElementAddHandler(&$arFields)
    {
        self::LogElement($arFields);
    }

    public static function OnAfterIBlockElementUpdateHandler(&$arFields)
    {
        self::LogElement($arFields);
    }

    private static function LogElement($arFields)
    {
        // Пропускаем, если это сам инфоблок LOG
        if ($arFields['IBLOCK_CODE'] === 'LOG') {
            return;
        }

        // Получаем информацию о текущем инфоблоке
        $iblockId = $arFields['IBLOCK_ID'];
        $iblockRes = CIBlock::GetByID($iblockId);
        if ($iblock = $iblockRes->Fetch()) {
            $iblockName = $iblock['NAME'];
            $iblockCode = $iblock['CODE'];
        } else {
            return;
        }

        // Получаем ID инфоблока LOG
        $logIblockRes = CIBlock::GetList([], ['CODE' => 'LOG']);
        if ($logIblock = $logIblockRes->Fetch()) {
            $logIblockId = $logIblock['ID'];
        } else {
            return;
        }

        // Проверяем/создаем раздел в LOG
        $sectionRes = CIBlockSection::GetList([], ['IBLOCK_ID' => $logIblockId, 'CODE' => $iblockCode]);
        if ($section = $sectionRes->Fetch()) {
            $sectionId = $section['ID'];
        } else {
            $bs = new CIBlockSection;
            $arSectionFields = [
                'IBLOCK_ID' => $logIblockId,
                'NAME' => $iblockName,
                'CODE' => $iblockCode,
                'ACTIVE' => 'Y',
            ];
            $sectionId = $bs->Add($arSectionFields);
            if (!$sectionId) {
                return;
            }
        }

        // Формируем путь разделов
        $sectionsPath = [];
        $currentSectionId = $arFields['IBLOCK_SECTION_ID'];
        while ($currentSectionId) {
            $secRes = CIBlockSection::GetByID($currentSectionId);
            if ($sec = $secRes->Fetch()) {
                $sectionsPath[] = $sec['NAME'];
                $currentSectionId = $sec['IBLOCK_SECTION_ID'];
            } else {
                break;
            }
        }
        $sectionsPath = array_reverse($sectionsPath);

        // Формируем строку для PREVIEW_TEXT
        $previewText = $iblockName;
        if (!empty($sectionsPath)) {
            $previewText .= ' -> ' . implode(' -> ', $sectionsPath);
        }
        $previewText .= ' -> ' . $arFields['NAME'];

        // Проверяем существование элемента в LOG
        $elementName = (string)$arFields['ID'];
        $existingRes = CIBlockElement::GetList([], [
            'IBLOCK_ID' => $logIblockId,
            'IBLOCK_SECTION_ID' => $sectionId,
            'NAME' => $elementName,
        ]);
        $el = new CIBlockElement;
        $arLoadFields = [
            'IBLOCK_ID' => $logIblockId,
            'IBLOCK_SECTION_ID' => $sectionId,
            'NAME' => $elementName,
            'ACTIVE_FROM' => date('d.m.Y H:i:s'),
            'PREVIEW_TEXT' => $previewText,
            'ACTIVE' => 'Y',
        ];

        if ($existing = $existingRes->Fetch()) {
            $el->Update($existing['ID'], $arLoadFields);
        } else {
            $el->Add($arLoadFields);
        }
    }

    public static function AgentCleanLogs()
    {
        // Получаем ID инфоблока LOG
        $logIblockRes = CIBlock::GetList([], ['CODE' => 'LOG']);
        if ($logIblock = $logIblockRes->Fetch()) {
            $logIblockId = $logIblock['ID'];
        } else {
            return 'AgentCleanLogs();';
        }

        // Получаем все элементы, отсортированные
        $rsElements = CIBlockElement::GetList(
            ['ACTIVE_FROM' => 'DESC'],
            ['IBLOCK_ID' => $logIblockId],
            false,
            false,
            ['ID']
        );
        $elements = [];
        while ($el = $rsElements->Fetch()) {
            $elements[] = $el['ID'];
        }

        // Если больше 10, удаляем старые
        if (count($elements) > 10) {
            $toDelete = array_slice($elements, 10);
            foreach ($toDelete as $id) {
                CIBlockElement::Delete($id);
            }
        }
    }
}
