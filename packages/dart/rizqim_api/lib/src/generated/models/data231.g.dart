// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data231.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data231 _$Data231FromJson(Map<String, dynamic> json) => Data231(
  enforce: json['enforce'] as bool,
  signingTills: (json['signing_tills'] as num).toInt(),
  unsignedTills: (json['unsigned_tills'] as List<dynamic>)
      .map((e) => UnsignedTills.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data231ToJson(Data231 instance) => <String, dynamic>{
  'enforce': instance.enforce,
  'signing_tills': instance.signingTills,
  'unsigned_tills': instance.unsignedTills,
};
