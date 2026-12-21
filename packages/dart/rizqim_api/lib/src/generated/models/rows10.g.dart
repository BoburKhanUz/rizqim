// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows10.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows10 _$Rows10FromJson(Map<String, dynamic> json) => Rows10(
  kind: Kind3.fromJson(json['kind'] as String),
  dueDate: DateTime.parse(json['due_date'] as String),
  amount: json['amount'] as num,
  uuid: json['uuid'] as String?,
);

Map<String, dynamic> _$Rows10ToJson(Rows10 instance) => <String, dynamic>{
  'uuid': instance.uuid,
  'kind': instance.kind,
  'due_date': instance.dueDate.toIso8601String(),
  'amount': instance.amount,
};
