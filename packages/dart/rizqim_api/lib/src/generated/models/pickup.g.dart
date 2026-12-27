// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pickup.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pickup _$PickupFromJson(Map<String, dynamic> json) => Pickup(
  branchName: json['branch_name'] as String,
  address: json['address'] as String?,
  phone: json['phone'] as String?,
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
);

Map<String, dynamic> _$PickupToJson(Pickup instance) => <String, dynamic>{
  'branch_name': instance.branchName,
  'address': instance.address,
  'phone': instance.phone,
  'lat': instance.lat,
  'lng': instance.lng,
};
