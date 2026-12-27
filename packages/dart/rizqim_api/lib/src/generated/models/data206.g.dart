// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data206.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data206 _$Data206FromJson(Map<String, dynamic> json) => Data206(
  enforce: json['enforce'] as bool,
  signingTills: (json['signing_tills'] as num).toInt(),
  unsignedTills: (json['unsigned_tills'] as List<dynamic>)
      .map((e) => UnsignedTills.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data206ToJson(Data206 instance) => <String, dynamic>{
  'enforce': instance.enforce,
  'signing_tills': instance.signingTills,
  'unsigned_tills': instance.unsignedTills,
};
