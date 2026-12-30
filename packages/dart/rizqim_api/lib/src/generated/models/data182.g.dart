// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data182.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data182 _$Data182FromJson(Map<String, dynamic> json) => Data182(
  receipt: Receipt.fromJson(json['receipt'] as Map<String, dynamic>),
  canRebuild: json['can_rebuild'] as bool,
  blockedReason: json['blocked_reason'] as String?,
  blockedMessage: json['blocked_message'] as String?,
  taxRegime: TaxRegime.fromJson(json['tax_regime'] as String?),
  total: json['total'] as String,
  vatTotal: VatTotal.fromJson(json['vat_total'] as Map<String, dynamic>),
  currentRegimeVatTotal: json['current_regime_vat_total'] as String?,
  oldLines: (json['old_lines'] as List<dynamic>)
      .map((e) => OldLines.fromJson(e as Map<String, dynamic>))
      .toList(),
  newLines: (json['new_lines'] as List<dynamic>?)
      ?.map((e) => NewLines.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data182ToJson(Data182 instance) => <String, dynamic>{
  'receipt': instance.receipt,
  'can_rebuild': instance.canRebuild,
  'blocked_reason': instance.blockedReason,
  'blocked_message': instance.blockedMessage,
  'tax_regime': instance.taxRegime,
  'total': instance.total,
  'vat_total': instance.vatTotal,
  'current_regime_vat_total': instance.currentRegimeVatTotal,
  'old_lines': instance.oldLines,
  'new_lines': instance.newLines,
};
