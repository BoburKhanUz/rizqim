// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data351.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data351 _$Data351FromJson(Map<String, dynamic> json) => Data351(
  already: json['already'] as bool,
  receipt: Receipt3.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data351ToJson(Data351 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
