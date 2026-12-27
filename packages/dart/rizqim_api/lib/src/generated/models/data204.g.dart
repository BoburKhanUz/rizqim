// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data204.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data204 _$Data204FromJson(Map<String, dynamic> json) => Data204(
  halls: (json['halls'] as List<dynamic>)
      .map((e) => Halls.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data204ToJson(Data204 instance) => <String, dynamic>{
  'halls': instance.halls,
};
