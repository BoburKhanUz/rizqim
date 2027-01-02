// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data38.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data38 _$Data38FromJson(Map<String, dynamic> json) => Data38(
  state: DeliveryState.fromJson(json['state'] as String),
  version: (json['version'] as num).toInt(),
);

Map<String, dynamic> _$Data38ToJson(Data38 instance) => <String, dynamic>{
  'state': instance.state,
  'version': instance.version,
};
