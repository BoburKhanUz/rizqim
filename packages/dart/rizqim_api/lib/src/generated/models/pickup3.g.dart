// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pickup3.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pickup3 _$Pickup3FromJson(Map<String, dynamic> json) => Pickup3(
  branchName: json['branch_name'] as String,
  address: json['address'] as String?,
  phone: json['phone'] as String?,
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
);

Map<String, dynamic> _$Pickup3ToJson(Pickup3 instance) => <String, dynamic>{
  'branch_name': instance.branchName,
  'address': instance.address,
  'phone': instance.phone,
  'lat': instance.lat,
  'lng': instance.lng,
};
