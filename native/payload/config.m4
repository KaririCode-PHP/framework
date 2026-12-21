PHP_ARG_ENABLE([kariricode-payload], [whether to enable the payload scanner],
  [AS_HELP_STRING([--enable-kariricode-payload], [Enable the KaririCode payload scanner])], [no])

if test "$PHP_KARIRICODE_PAYLOAD" != "no"; then
  PHP_NEW_EXTENSION([kariricode_payload], [kariricode_payload.c], [$ext_shared])
fi
