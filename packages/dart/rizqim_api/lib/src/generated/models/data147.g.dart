// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data147.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data147 _$Data147FromJson(Map<String, dynamic> json) => Data147(
  halls: (json['halls'] as List<dynamic>)
      .map((e) => Halls.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data147ToJson(Data147 instance) => <String, dynamic>{
  'halls': instance.halls,
};
