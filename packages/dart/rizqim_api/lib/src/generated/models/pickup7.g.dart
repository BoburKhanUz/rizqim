// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pickup7.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pickup7 _$Pickup7FromJson(Map<String, dynamic> json) => Pickup7(
  branchName: json['branch_name'] as String,
  address: json['address'] as String?,
  phone: json['phone'] as String?,
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
);

Map<String, dynamic> _$Pickup7ToJson(Pickup7 instance) => <String, dynamic>{
  'branch_name': instance.branchName,
  'address': instance.address,
  'phone': instance.phone,
  'lat': instance.lat,
  'lng': instance.lng,
};
