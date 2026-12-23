// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data321.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data321 _$Data321FromJson(Map<String, dynamic> json) => Data321(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data321ToJson(Data321 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
