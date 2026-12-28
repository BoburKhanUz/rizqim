// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data330.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data330 _$Data330FromJson(Map<String, dynamic> json) => Data330(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data330ToJson(Data330 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
