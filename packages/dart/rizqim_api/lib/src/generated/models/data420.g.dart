// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data420.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data420 _$Data420FromJson(Map<String, dynamic> json) => Data420(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data420ToJson(Data420 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};
