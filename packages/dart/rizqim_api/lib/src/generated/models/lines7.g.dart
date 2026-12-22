// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines7 _$Lines7FromJson(Map<String, dynamic> json) => Lines7(
  key: StatementLine.fromJson(json['key'] as String),
  label: json['label'] as String,
  amount: json['amount'] as String,
  count: (json['count'] as num).toInt(),
);

Map<String, dynamic> _$Lines7ToJson(Lines7 instance) => <String, dynamic>{
  'key': instance.key,
  'label': instance.label,
  'amount': instance.amount,
  'count': instance.count,
};
