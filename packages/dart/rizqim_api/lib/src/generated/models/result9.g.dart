// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'result9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Result9 _$Result9FromJson(Map<String, dynamic> json) => Result9(
  receiptUuid: json['receipt_uuid'] as String,
  lines: (json['lines'] as num).toInt(),
  created: (json['created'] as num).toInt(),
  total: json['total'] as String,
);

Map<String, dynamic> _$Result9ToJson(Result9 instance) => <String, dynamic>{
  'receipt_uuid': instance.receiptUuid,
  'lines': instance.lines,
  'created': instance.created,
  'total': instance.total,
};
