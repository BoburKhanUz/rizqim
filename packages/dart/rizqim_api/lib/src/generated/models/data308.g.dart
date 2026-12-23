// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data308.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data308 _$Data308FromJson(Map<String, dynamic> json) => Data308(
  bookings: (json['bookings'] as List<dynamic>)
      .map((e) => Bookings.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data308ToJson(Data308 instance) => <String, dynamic>{
  'bookings': instance.bookings,
};
