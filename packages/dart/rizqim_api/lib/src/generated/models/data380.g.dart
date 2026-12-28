// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data380.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data380 _$Data380FromJson(Map<String, dynamic> json) => Data380(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order9.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data380ToJson(Data380 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};
