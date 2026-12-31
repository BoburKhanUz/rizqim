// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data412.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data412 _$Data412FromJson(Map<String, dynamic> json) => Data412(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data412ToJson(Data412 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};
