// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'summary2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Summary2 _$Summary2FromJson(Map<String, dynamic> json) => Summary2(
  key: StatementSummaryRow.fromJson(json['key'] as String),
  label: json['label'] as String,
  amount: json['amount'] as String,
  netEffect: json['net_effect'] as String,
);

Map<String, dynamic> _$Summary2ToJson(Summary2 instance) => <String, dynamic>{
  'key': instance.key,
  'label': instance.label,
  'amount': instance.amount,
  'net_effect': instance.netEffect,
};
