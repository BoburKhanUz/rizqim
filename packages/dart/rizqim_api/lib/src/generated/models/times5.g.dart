// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'times5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Times5 _$Times5FromJson(Map<String, dynamic> json) => Times5(
  averagePrepSeconds: (json['average_prep_seconds'] as num?)?.toInt(),
  averageDeliverySeconds: (json['average_delivery_seconds'] as num?)?.toInt(),
);

Map<String, dynamic> _$Times5ToJson(Times5 instance) => <String, dynamic>{
  'average_prep_seconds': instance.averagePrepSeconds,
  'average_delivery_seconds': instance.averageDeliverySeconds,
};
