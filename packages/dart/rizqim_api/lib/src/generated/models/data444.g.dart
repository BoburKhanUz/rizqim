// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data444.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data444 _$Data444FromJson(Map<String, dynamic> json) => Data444(
  booking: Booking.fromJson(json['booking'] as Map<String, dynamic>),
  order: Order10.fromJson(json['order'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data444ToJson(Data444 instance) => <String, dynamic>{
  'booking': instance.booking,
  'order': instance.order,
};
