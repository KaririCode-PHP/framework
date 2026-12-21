#ifdef HAVE_CONFIG_H
#include "config.h"
#endif
#include "php.h"
#include "Zend/zend_call_stack.h"

/* No dereference, allocation, callbacks or retained pointers. A negative
 * answer always delegates to the PHP implementation, including sparse
 * tables whose physical scan would exceed the work budget. */
static bool kc_plain_tree(HashTable *table, uint32_t depth, uint32_t *left)
{
#ifdef ZEND_CHECK_STACK_LIMIT
    if (zend_call_stack_overflowed(EG(stack_limit))) {
        return false;
    }
#endif
    if (depth >= 64 || table->nNumUsed > *left) {
        return false;
    }
    *left -= table->nNumUsed;

    zval *cell;
    ZEND_HASH_FOREACH_VAL(table, cell) {
        switch (Z_TYPE_P(cell)) {
            case IS_NULL:
            case IS_FALSE:
            case IS_TRUE:
            case IS_LONG:
            case IS_DOUBLE:
            case IS_STRING:
                break;
            case IS_ARRAY:
                if (!kc_plain_tree(Z_ARRVAL_P(cell), depth + 1, left)) {
                    return false;
                }
                break;
            default:
                return false;
        }
    } ZEND_HASH_FOREACH_END();

    return true;
}

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_kc_plain, 0, 1, _IS_BOOL, 0)
    ZEND_ARG_TYPE_INFO(0, data, IS_ARRAY, 0)
ZEND_END_ARG_INFO()

PHP_METHOD(KcPayloadScannerV1, accepts)
{
    HashTable *data;
    ZEND_PARSE_PARAMETERS_START(1, 1)
        Z_PARAM_ARRAY_HT(data)
    ZEND_PARSE_PARAMETERS_END();

    uint32_t left = 1000000;
    RETURN_BOOL(kc_plain_tree(data, 0, &left));
}

static const zend_function_entry kc_functions[] = {
    PHP_ME(KcPayloadScannerV1, accepts, arginfo_kc_plain, ZEND_ACC_PUBLIC | ZEND_ACC_STATIC)
    PHP_FE_END
};

PHP_MINIT_FUNCTION(kariricode_payload)
{
    (void) type;
    (void) module_number;
    zend_class_entry ce;
    INIT_NS_CLASS_ENTRY(ce, "KaririCode\\Native", "PayloadScannerV1", kc_functions);
    zend_register_internal_class(&ce)->ce_flags |= ZEND_ACC_FINAL;
    return SUCCESS;
}

zend_module_entry kariricode_payload_module_entry = {
    STANDARD_MODULE_HEADER,
    "kariricode_payload",
    NULL,
    PHP_MINIT(kariricode_payload), NULL, NULL, NULL, NULL,
    "0.1.0",
    STANDARD_MODULE_PROPERTIES
};

#ifdef COMPILE_DL_KARIRICODE_PAYLOAD
#ifdef ZTS
ZEND_TSRMLS_CACHE_DEFINE()
#endif
ZEND_GET_MODULE(kariricode_payload)
#endif
