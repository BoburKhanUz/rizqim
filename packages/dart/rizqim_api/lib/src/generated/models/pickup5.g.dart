// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'pickup5.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Pickup5 _$Pickup5FromJson(Map<String, dynamic> json) => Pickup5(
  branchName: json['branch_name'] as String,
  address: json['address'] as String?,
  phone: json['phone'] as String?,
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
);

Map<String, dynamic> _$Pickup5ToJson(Pickup5 instance) => <String, dynamic>{
  'branch_name': instance.branchName,
  'address': instance.address,
  'phone': instance.phone,
  'lat': instance.lat,
  'lng': instance.lng,
};
