<?php
/**
 * New-entry catalog, V2.532.
 * Branches: DIRECTORY.xlsx, sheet " 2026", A2:D80.
 * Categories: GENERAL CHARGES MONITORING (5).xlsx, CATEGORY columns per type.
 * OCAMPOS area -> OFJI is the user-requested reporting label.
 * Group comes from OCAMPOS area or explicit -OCAMPOS branch suffix; otherwise SW.
 * Historical records are never rewritten by this catalog.
 */
function acd_entry_catalog() {
    static $catalog = null;
    if ($catalog === null) {
        $catalog = json_decode(<<<'JSON'
{
    "branches": {
        "ACCTG": {
            "group": "SW",
            "area": "FINANCE",
            "company": "2LOG INC"
        },
        "ADMIN": {
            "group": "SW",
            "area": "MP",
            "company": "2LOG INC"
        },
        "ANGO": {
            "group": "SW",
            "area": "MM3",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "ASIA": {
            "group": "SW",
            "area": "MM1",
            "company": "CORTONA TRADING CORP"
        },
        "AUDIT": {
            "group": "SW",
            "area": "FINANCE",
            "company": "2LOG INC"
        },
        "AYLA": {
            "group": "SW",
            "area": "MM1",
            "company": "VICENZA TRADING CORP"
        },
        "BACO": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "VICENZA TRADING CORP"
        },
        "BALI": {
            "group": "SW",
            "area": "NORTH",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "BICU": {
            "group": "SW",
            "area": "SOUTH (M)",
            "company": "POSITANO TRADING CORP"
        },
        "BILLING": {
            "group": "SW",
            "area": "FINANCE",
            "company": "2LOG INC"
        },
        "BTGS": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "ORVIETO TRADING CORP"
        },
        "CENT": {
            "group": "SW",
            "area": "MM1",
            "company": "POSITANO TRADING CORP"
        },
        "CLRK": {
            "group": "SW",
            "area": "NORTH",
            "company": "CORTONA TRADING CORP"
        },
        "DSMA": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "ORVIETO TRADING CORP"
        },
        "ERMI": {
            "group": "SW",
            "area": "MM1",
            "company": "STERLING WAREHOUSE INC"
        },
        "FAR3": {
            "group": "SW",
            "area": "MM2",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "FILI": {
            "group": "SW",
            "area": "SOUTH (M)",
            "company": "VICENZA TRADING CORP"
        },
        "FISH": {
            "group": "SW",
            "area": "MM1",
            "company": "POSITANO TRADING CORP"
        },
        "GALE": {
            "group": "SW",
            "area": "MM2",
            "company": "STERLING WAREHOUSE INC"
        },
        "GEN3": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "ORVIETO TRADING CORP"
        },
        "GLOR": {
            "group": "SW",
            "area": "MM1",
            "company": "VICENZA TRADING CORP"
        },
        "HILS": {
            "group": "SW",
            "area": "MM2",
            "company": "VICENZA TRADING CORP"
        },
        "JARO": {
            "group": "SW",
            "area": "VISAYAS",
            "company": "VICENZA TRADING CORP"
        },
        "JOSE": {
            "group": "SW",
            "area": "MM1",
            "company": "STERLING WAREHOUSE INC"
        },
        "KINA": {
            "group": "SW",
            "area": "MM3",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "LCNA": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "ORVIETO TRADING CORP"
        },
        "LIM2": {
            "group": "SW",
            "area": "MINDANAO",
            "company": "CORTONA TRADING CORP"
        },
        "LIP2": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "CORTONA TRADING CORP"
        },
        "LZRO": {
            "group": "SW",
            "area": "MM1",
            "company": "CORTONA TRADING CORP"
        },
        "MAIN": {
            "group": "SW",
            "area": "MM3",
            "company": "CORTONA TRADING CORP"
        },
        "MAN2": {
            "group": "SW",
            "area": "MM3",
            "company": "POSITANO TRADING CORP"
        },
        "MANI": {
            "group": "SW",
            "area": "MM1",
            "company": "VICENZA TRADING CORP"
        },
        "MEGA": {
            "group": "SW",
            "area": "MM2",
            "company": "POSITANO TRADING CORP"
        },
        "MIS": {
            "group": "SW",
            "area": "MP",
            "company": "2LOG INC"
        },
        "MKTG": {
            "group": "SW",
            "area": "MARKETING",
            "company": "2LOG INC"
        },
        "MLAO": {
            "group": "SW",
            "area": "MM1",
            "company": "ORVIETO TRADING CORP"
        },
        "MRKT": {
            "group": "SW",
            "area": "MM2",
            "company": "ORVIETO TRADING CORP"
        },
        "MRKT2": {
            "group": "SW",
            "area": "MM2",
            "company": "ORVIETO TRADING CORP"
        },
        "NAGA": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "VICENZA TRADING CORP"
        },
        "NOM2": {
            "group": "SW",
            "area": "MM2",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "NOMA": {
            "group": "SW",
            "area": "MM3",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "NOVA": {
            "group": "SW",
            "area": "MM2",
            "company": "STERLING WAREHOUSE INC"
        },
        "OBIC": {
            "group": "OCAMPOS",
            "area": "OFJI",
            "company": "ALMANDITE VENTURES INC"
        },
        "OFAR": {
            "group": "OCAMPOS",
            "area": "OFJI",
            "company": "CRYSSOBERYL VENTURES, INC."
        },
        "OGAL": {
            "group": "OCAMPOS",
            "area": "OFJI",
            "company": "OCAMPO'S VENTURES INC"
        },
        "OMEG": {
            "group": "OCAMPOS",
            "area": "OFJI",
            "company": "ARTCHIC VENTURES INC"
        },
        "OMOA": {
            "group": "OCAMPOS",
            "area": "OFJI",
            "company": "OCAMPO'S VENTURES INC"
        },
        "ONLINE": {
            "group": "SW",
            "area": "ONLINE",
            "company": "2LOG INC"
        },
        "ORMI": {
            "group": "OCAMPOS",
            "area": "OFJI",
            "company": "CRYSSOBERYL VENTURES, INC."
        },
        "PAMP": {
            "group": "SW",
            "area": "NORTH",
            "company": "STERLING WAREHOUSE INC"
        },
        "PMMD": {
            "group": "SW",
            "area": "MP",
            "company": "SAN GIMIGNANO HOLDINGS INC"
        },
        "POLO": {
            "group": "SW",
            "area": "MM3",
            "company": "ORVIETO TRADING CORP"
        },
        "PROD-OCAMPOS": {
            "group": "OCAMPOS",
            "area": "IM",
            "company": "2LOG INC"
        },
        "PROD-SW": {
            "group": "SW",
            "area": "IM",
            "company": "2LOG INC"
        },
        "PTX2": {
            "group": "SW",
            "area": "SOUTH (M)",
            "company": "VICENZA TRADING CORP"
        },
        "ROSA": {
            "group": "SW",
            "area": "SOUTH (M)",
            "company": "CORTONA TRADING CORP"
        },
        "SBAC": {
            "group": "SW",
            "area": "VISAYAS",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "SCAB": {
            "group": "SW",
            "area": "NORTH",
            "company": "CORTONA TRADING CORP"
        },
        "SCBU": {
            "group": "SW",
            "area": "VISAYAS",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "SCDO": {
            "group": "SW",
            "area": "MINDANAO",
            "company": "CORTONA TRADING CORP"
        },
        "SDAV": {
            "group": "SW",
            "area": "MINDANAO",
            "company": "VICENZA TRADING CORP"
        },
        "SGEN": {
            "group": "SW",
            "area": "MINDANAO",
            "company": "POSITANO TRADING CORP"
        },
        "SIDE": {
            "group": "SW",
            "area": "VISAYAS",
            "company": "VICENZA TRADING CORP"
        },
        "SILO": {
            "group": "SW",
            "area": "VISAYAS",
            "company": "VICENZA TRADING CORP"
        },
        "SM-OCAMPOS": {
            "group": "OCAMPOS",
            "area": "IM",
            "company": "2LOG INC"
        },
        "SM-SW": {
            "group": "SW",
            "area": "IM",
            "company": "2LOG INC"
        },
        "SMBB": {
            "group": "SW",
            "area": "NORTH",
            "company": "STERLING WAREHOUSE INC"
        },
        "SMCL": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "SMLU": {
            "group": "SW",
            "area": "NORTH",
            "company": "STERLING WAREHOUSE INC"
        },
        "SNAG": {
            "group": "SW",
            "area": "MM3",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "SOUT": {
            "group": "SW",
            "area": "SOUTH (M)",
            "company": "POSITANO TRADING CORP"
        },
        "SPAB": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "ORVIETO TRADING CORP"
        },
        "STAR": {
            "group": "SW",
            "area": "NORTH",
            "company": "STERLING WAREHOUSE INC"
        },
        "STAY": {
            "group": "SW",
            "area": "MM3",
            "company": "MONTEPULCIANO TRADING CORP"
        },
        "STLU": {
            "group": "SW",
            "area": "MM3",
            "company": "STERLING WAREHOUSE INC"
        },
        "TNZA": {
            "group": "SW",
            "area": "SOUTH (P)",
            "company": "VICENZA TRADING CORP"
        },
        "TREASURY": {
            "group": "SW",
            "area": "FINANCE",
            "company": "2LOG INC"
        },
        "TRIO": {
            "group": "SW",
            "area": "MINDANAO",
            "company": "CORTONA TRADING CORP"
        },
        "VENI": {
            "group": "SW",
            "area": "MM2",
            "company": "ORVIETO TRADING CORP"
        }
    },
    "categories": {
        "LOST_PRODUCT": {
            "detail": [
                "AFTER CARE SOLUTION",
                "ARGOLIA",
                "BRACELET",
                "CERTIFICATE",
                "CHARM",
                "CLEANING CREAM",
                "EAR GEL",
                "EARRINGS",
                "EBP",
                "GLOVES",
                "LOCK",
                "NECKLACE",
                "PENDANT",
                "PKG",
                "PLATES",
                "RING",
                "SAMPLES",
                "SET",
                "STEEL",
                "TITANIUM",
                "TUNGSTEN",
                "WATCH"
            ]
        },
        "SR": {
            "negative": [
                "AFTER CARE SOLUTION",
                "ARGOLIA",
                "BRACELET",
                "CERTIFICATE",
                "CHARM",
                "CLEANING CREAM",
                "EAR GEL",
                "EARRINGS",
                "EBP",
                "GLOVES",
                "LOCK",
                "NECKLACE",
                "PENDANT",
                "PKG",
                "PLATES",
                "RING",
                "SAMPLES",
                "SET",
                "STEEL",
                "TITANIUM",
                "TUNGSTEN",
                "WATCH"
            ],
            "positive": [
                "AFTER CARE SOLUTION",
                "ARGOLIA",
                "BRACELET",
                "CERTIFICATE",
                "CHARM",
                "CLEANING CREAM",
                "EAR GEL",
                "EARRINGS",
                "EBP",
                "GLOVES",
                "LOCK",
                "NECKLACE",
                "PENDANT",
                "PKG",
                "PLATES",
                "RING",
                "SAMPLES",
                "SET",
                "STEEL",
                "TITANIUM",
                "TUNGSTEN",
                "WATCH"
            ]
        },
        "ACCOUNTABILITY": {
            "detail": [
                "OFFICE SUPPLIES",
                "OFFICE EQUIPMENT",
                "COMPUTER EQUIPMENT & SYSTEM",
                "COMPUTER PERIPHERALS",
                "COMMUNICATION DEVICE",
                "CAMERA ACCESSORIES",
                "PAYMENT GATEWAY DISPLAY",
                "FURNITURE & FIXTURES",
                "TRANSPORTATION EQUIPMENT",
                "MARKETING COLLATERALS"
            ]
        },
        "OTHER_CHARGES": {
            "detail": [
                "BARCODE CHARGES",
                "CERTIFICATE CHARGES",
                "DEFECTIVE CHARGES",
                "DEFECTIVE WHOLE CHARGE",
                "PETTY CASH CHARGES",
                "SERVICES CHARGES"
            ]
        }
    }
}
JSON
        , true);
    }
    return $catalog;
}

function acd_entry_validate($category, $detail, $negative, $positive, $existing = null) {
    $catalog = acd_entry_catalog()['categories'][$category] ?? [];
    $fields = ['detail'=>'detail_category', 'negative'=>'negative_category', 'positive'=>'positive_category'];
    foreach (['detail'=>$detail, 'negative'=>$negative, 'positive'=>$positive] as $kind=>$value) {
        if ($value !== '' && !in_array($value, $catalog[$kind] ?? [], true)) {
            if ($existing && $existing['category'] === $category && strtoupper(trim((string)($existing[$fields[$kind]] ?? ''))) === $value) continue;
            throw new Exception('Select a valid ' . $kind . ' category for this Charges Type.');
        }
    }
}
