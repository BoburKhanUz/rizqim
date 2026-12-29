// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data381.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data381 _$Data381FromJson(Map<String, dynamic> json) => Data381(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data381ToJson(Data381 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
