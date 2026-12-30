// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data264.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data264 _$Data264FromJson(Map<String, dynamic> json) => Data264(
  enforce: json['enforce'] as bool,
  signingTills: (json['signing_tills'] as num).toInt(),
  unsignedTills: (json['unsigned_tills'] as List<dynamic>)
      .map((e) => UnsignedTills.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data264ToJson(Data264 instance) => <String, dynamic>{
  'enforce': instance.enforce,
  'signing_tills': instance.signingTills,
  'unsigned_tills': instance.unsignedTills,
};
