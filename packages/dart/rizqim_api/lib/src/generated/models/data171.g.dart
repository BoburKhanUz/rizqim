// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data171.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data171 _$Data171FromJson(Map<String, dynamic> json) => Data171(
  halls: (json['halls'] as List<dynamic>)
      .map((e) => Halls.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data171ToJson(Data171 instance) => <String, dynamic>{
  'halls': instance.halls,
};
