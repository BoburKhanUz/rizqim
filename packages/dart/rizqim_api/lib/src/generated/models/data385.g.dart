// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data385.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data385 _$Data385FromJson(Map<String, dynamic> json) => Data385(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data385ToJson(Data385 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
