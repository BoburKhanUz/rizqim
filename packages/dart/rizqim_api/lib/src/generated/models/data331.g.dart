// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data331.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data331 _$Data331FromJson(Map<String, dynamic> json) => Data331(
  already: json['already'] as bool,
  receipt: Receipt2.fromJson(json['receipt'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data331ToJson(Data331 instance) => <String, dynamic>{
  'already': instance.already,
  'receipt': instance.receipt,
};
