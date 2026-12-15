<?php

namespace App\Exceptions;

use Exception;

/**
 * Recusa de uma operação nos catálogos do CRM (funis, etapas e motivos de
 * perda): registro em uso, funil padrão, última etapa ativa ou motivo de
 * sistema (P11, P22). A mensagem é em pt-BR e chega como flash `warning`.
 */
class CrmCatalogRefusalException extends Exception {}
