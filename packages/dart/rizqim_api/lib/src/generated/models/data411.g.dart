// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data411.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data411 _$Data411FromJson(Map<String, dynamic> json) => Data411(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data411ToJson(Data411 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};
