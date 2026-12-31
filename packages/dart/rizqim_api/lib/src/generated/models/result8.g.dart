// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'result8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Result8 _$Result8FromJson(Map<String, dynamic> json) => Result8(
  receiptUuid: json['receipt_uuid'] as String,
  lines: (json['lines'] as num).toInt(),
  created: (json['created'] as num).toInt(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Result8ToJson(Result8 instance) => <String, dynamic>{
  'receipt_uuid': instance.receiptUuid,
  'lines': instance.lines,
  'created': instance.created,
  'total': instance.total,
};
