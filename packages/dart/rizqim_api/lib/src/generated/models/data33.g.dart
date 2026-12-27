// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data33.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data33 _$Data33FromJson(Map<String, dynamic> json) => Data33(
  preferences: (json['preferences'] as List<dynamic>)
      .map((e) => Preferences2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data33ToJson(Data33 instance) => <String, dynamic>{
  'preferences': instance.preferences,
};
