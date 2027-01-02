// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data439.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data439 _$Data439FromJson(Map<String, dynamic> json) => Data439(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data439ToJson(Data439 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};
