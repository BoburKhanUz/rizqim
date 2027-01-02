// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data272.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data272 _$Data272FromJson(Map<String, dynamic> json) => Data272(
  enforce: json['enforce'] as bool,
  signingTills: (json['signing_tills'] as num).toInt(),
  unsignedTills: (json['unsigned_tills'] as List<dynamic>)
      .map((e) => UnsignedTills.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data272ToJson(Data272 instance) => <String, dynamic>{
  'enforce': instance.enforce,
  'signing_tills': instance.signingTills,
  'unsigned_tills': instance.unsignedTills,
};
