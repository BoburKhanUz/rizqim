// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lines2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Lines2 _$Lines2FromJson(Map<String, dynamic> json) => Lines2(
  key: StatementLine.fromJson(json['key'] as String),
  label: json['label'] as String,
  amount: json['amount'] as String,
  count: (json['count'] as num).toInt(),
);

Map<String, dynamic> _$Lines2ToJson(Lines2 instance) => <String, dynamic>{
  'key': instance.key,
  'label': instance.label,
  'amount': instance.amount,
  'count': instance.count,
};
