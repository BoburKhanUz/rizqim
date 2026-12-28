// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dropoff.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Dropoff _$DropoffFromJson(Map<String, dynamic> json) => Dropoff(
  address: json['address'] as String?,
  entrance: json['entrance'] as String?,
  floor: json['floor'] as String?,
  apartment: json['apartment'] as String?,
  note: json['note'] as String?,
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
);

Map<String, dynamic> _$DropoffToJson(Dropoff instance) => <String, dynamic>{
  'address': instance.address,
  'entrance': instance.entrance,
  'floor': instance.floor,
  'apartment': instance.apartment,
  'note': instance.note,
  'lat': instance.lat,
  'lng': instance.lng,
};
