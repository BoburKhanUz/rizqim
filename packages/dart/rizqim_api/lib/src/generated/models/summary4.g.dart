// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary4.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary4 _$Summary4FromJson(Map<String, dynamic> json) => Summary4(
  key: StatementSummaryRow.fromJson(json['key'] as String),
  label: json['label'] as String,
  amount: json['amount'] as String,
  netEffect: json['net_effect'] as String,
);

Map<String, dynamic> _$Summary4ToJson(Summary4 instance) => <String, dynamic>{
  'key': instance.key,
  'label': instance.label,
  'amount': instance.amount,
  'net_effect': instance.netEffect,
};
