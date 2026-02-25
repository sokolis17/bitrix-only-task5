<?php

namespace Test\Log;

use Bitrix\Main\Loader;

class Logger
{
    const LOG_IBLOCK_CODE = 'LOG';

    public static function onElementChange(array &$arFields)
    {
        // Проверяем ID и подключаем модуль
        if (!isset($arFields['ID']) || $arFields['ID'] <= 0) return;
        if (!Loader::includeModule('iblock')) return;

        // Получаем ID инфоблока LOG
        $logIblockId = self::getIblockIdByCode(self::LOG_IBLOCK_CODE);
        
        // Защита от рекурсии
        if (!$logIblockId || $arFields['IBLOCK_ID'] == $logIblockId) {
            return;
        }

        // 3. Получаем имя и код текущего инфоблока
        $rsIblock = \CIBlock::GetByID($arFields['IBLOCK_ID']);
        if ($arIblock = $rsIblock->Fetch()) {
            $iblockName = $arIblock['NAME'];
            $iblockCode = $arIblock['CODE'];
        } else {
            return;
        }

        // 4. Формируем путь
        $pathString = $iblockName;
        
        // Разделы 
        $sectionId = false;
        if (isset($arFields['IBLOCK_SECTION'][0])) {
            $sectionId = $arFields['IBLOCK_SECTION'][0];
        } elseif (isset($arFields['IBLOCK_SECTION']) && !is_array($arFields['IBLOCK_SECTION'])) {
            $sectionId = $arFields['IBLOCK_SECTION'];
        }

        if ($sectionId) {
            $rsPath = \CIBlockSection::GetNavChain($arFields['IBLOCK_ID'], $sectionId, ['ID', 'NAME']);
            while ($arPath = $rsPath->Fetch()) {
                $pathString .= ' -> ' . $arPath['NAME'];
            }
        }

        // Имя элемента
        $elementName = $arFields['NAME'];
        if (empty($elementName)) {
            $res = \CIBlockElement::GetByID($arFields['ID']);
            if ($elem = $res->GetNext()) $elementName = $elem['NAME'];
        }
        $pathString .= ' -> ' . $elementName;

        // 5. Ищем/создаем раздел в LOG 
        $logSectionId = self::getOrCreateLogSection($logIblockId, $iblockName, $iblockCode);

        // 6. Добавляем запись
        $el = new \CIBlockElement;
        $arLoadArray = [
            "IBLOCK_SECTION_ID" => $logSectionId,
            "IBLOCK_ID"         => $logIblockId,
            "NAME"              => $arFields['ID'],       
            "ACTIVE_FROM"       => date('d.m.Y H:i:s'),    
            "PREVIEW_TEXT"      => $pathString,            
            "ACTIVE"            => "Y",
        ];
        $el->Add($arLoadArray);
    }

    public static function AgentCleanLogs()
    {
        // Подключаем модуль iblock внутри агента
        if (!Loader::includeModule('iblock')) {
            return "\Test\Log\Logger::AgentClearLogs();"; 
        }

        $logIblockId = self::getIblockIdByCode(self::LOG_IBLOCK_CODE);
        if (!$logIblockId) {
            return "\Test\Log\Logger::AgentClearLogs();";
        }

        // Сортируем 
        $rsElements = \CIBlockElement::GetList(
            ['ID' => 'DESC'],
            ['IBLOCK_ID' => $logIblockId],
            false,
            false,
            ['ID']
        );

        $count = 0;
        while ($arElement = $rsElements->Fetch()) {
            $count++;
            // Первые 10 пропускаем, остальные удаляем
            if ($count > 10) {
                \CIBlockElement::Delete($arElement['ID']);
            }
        }

        return "\Test\Log\Logger::AgentCleanLogs();";
    }

    // Вспомогательные методы
    private static function getOrCreateLogSection($iblockId, $name, $code)
    {
        $code = $code ?: 'NO_CODE_' . rand(100, 999);
        $rsSection = \CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code], false, ['ID']);
        if ($arSection = $rsSection->Fetch()) return $arSection['ID'];

        $bs = new \CIBlockSection;
        return $bs->Add(["ACTIVE" => "Y", "IBLOCK_ID" => $iblockId, "NAME" => $name, "CODE" => $code]);
    }

    private static function getIblockIdByCode($code)
    {
        $res = \CIBlock::GetList([], ['CODE' => $code, 'CHECK_PERMISSIONS' => 'N']);
        if ($arRes = $res->Fetch()) return $arRes['ID'];
        return false;
    }
}