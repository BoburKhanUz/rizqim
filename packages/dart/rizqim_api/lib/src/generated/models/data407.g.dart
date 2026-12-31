// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data407.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data407 _$Data407FromJson(Map<String, dynamic> json) => Data407(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data407ToJson(Data407 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};
