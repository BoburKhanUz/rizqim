// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data390.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data390 _$Data390FromJson(Map<String, dynamic> json) => Data390(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data390ToJson(Data390 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};
