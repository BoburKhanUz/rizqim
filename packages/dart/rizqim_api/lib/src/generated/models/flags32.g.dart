// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'flags32.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Flags32 _$Flags32FromJson(Map<String, dynamic> json) => Flags32(
  flag: json['flag'] as String,
  opId: json['op_id'] as String?,
  amount: json['amount'] as String?,
  name: json['name'] as String?,
);

Map<String, dynamic> _$Flags32ToJson(Flags32 instance) => <String, dynamic>{
  'flag': instance.flag,
  'op_id': instance.opId,
  'amount': instance.amount,
  'name': instance.name,
};
