// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dropoff2.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Dropoff2 _$Dropoff2FromJson(Map<String, dynamic> json) => Dropoff2(
  address: json['address'] as String?,
  entrance: json['entrance'] as String?,
  floor: json['floor'] as String?,
  apartment: json['apartment'] as String?,
  note: json['note'] as String?,
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
);

Map<String, dynamic> _$Dropoff2ToJson(Dropoff2 instance) => <String, dynamic>{
  'address': instance.address,
  'entrance': instance.entrance,
  'floor': instance.floor,
  'apartment': instance.apartment,
  'note': instance.note,
  'lat': instance.lat,
  'lng': instance.lng,
};
