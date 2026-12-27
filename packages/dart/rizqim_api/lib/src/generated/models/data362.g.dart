// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data362.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data362 _$Data362FromJson(Map<String, dynamic> json) => Data362(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data362ToJson(Data362 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};
