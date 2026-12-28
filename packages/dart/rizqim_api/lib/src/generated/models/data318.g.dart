// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data318.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data318 _$Data318FromJson(Map<String, dynamic> json) => Data318(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data318ToJson(Data318 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
