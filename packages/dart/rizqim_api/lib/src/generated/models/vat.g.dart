// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'vat.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Vat _$VatFromJson(Map<String, dynamic> json) => Vat(
  status: json['status'] as String,
  payer: json['payer'] as bool?,
  taxRegime: json['tax_regime'] as String,
  detail: json['detail'] as String?,
);

Map<String, dynamic> _$VatToJson(Vat instance) => <String, dynamic>{
  'status': instance.status,
  'payer': instance.payer,
  'tax_regime': instance.taxRegime,
  'detail': instance.detail,
};
