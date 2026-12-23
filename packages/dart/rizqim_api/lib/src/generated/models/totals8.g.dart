// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'totals8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Totals8 _$Totals8FromJson(Map<String, dynamic> json) => Totals8(
  shortageAmount: json['shortage_amount'] as String,
  surplusAmount: json['surplus_amount'] as String,
  shortageAmountPartial: json['shortage_amount_partial'] as bool,
  surplusAmountPartial: json['surplus_amount_partial'] as bool,
);

Map<String, dynamic> _$Totals8ToJson(Totals8 instance) => <String, dynamic>{
  'shortage_amount': instance.shortageAmount,
  'surplus_amount': instance.surplusAmount,
  'shortage_amount_partial': instance.shortageAmountPartial,
  'surplus_amount_partial': instance.surplusAmountPartial,
};
