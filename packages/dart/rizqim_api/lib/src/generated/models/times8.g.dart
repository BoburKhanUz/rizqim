// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'times8.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Times8 _$Times8FromJson(Map<String, dynamic> json) => Times8(
  averagePrepSeconds: (json['average_prep_seconds'] as num?)?.toInt(),
  averageDeliverySeconds: (json['average_delivery_seconds'] as num?)?.toInt(),
);

Map<String, dynamic> _$Times8ToJson(Times8 instance) => <String, dynamic>{
  'average_prep_seconds': instance.averagePrepSeconds,
  'average_delivery_seconds': instance.averageDeliverySeconds,
};
